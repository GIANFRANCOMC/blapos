const fs = require('node:fs');
const path = require('node:path');

if (process.env.BLAPOS_RUN_SCALE !== '1') throw new Error('Set BLAPOS_RUN_SCALE=1 explicitly.');
const root = path.resolve(__dirname, '../..');
const directory = path.join(root, 'storage/app/customers-scale-qa');
const read = name => JSON.parse(fs.readFileSync(path.join(directory, `${name}.json`)));
function phpunitSummary(name) {
    const log = fs.readFileSync(path.join(directory, name), 'utf8');
    const result = log.match(/OK \((\d+) tests?, (\d+) assertions?\)/);
    if (!result) throw new Error(`No passing PHPUnit result: ${name}`);
    return {tests: Number(result[1]), assertions: Number(result[2])};
}
const frontendLog = fs.readFileSync(path.join(directory, 'frontend-tests-final.log'), 'utf8');
const frontendCount = frontendLog.match(/ℹ pass (\d+)/);
if (!frontendCount || !/ℹ fail 0\b/.test(frontendLog)) throw new Error('No passing frontend result.');
const dataset = read('dataset');
delete dataset.manifest;
const generated = read('export-result');
delete generated.path;
delete generated.task_id;
const before = read('matrix-baseline');
const after = read('matrix-after');
const equivalent = after.operations.filter(item => item.fingerprints.length && before.operations.some(old => old.name === item.name && old.fingerprints.length));
for (const item of equivalent) {
    const old = before.operations.find(old => old.name === item.name);
    if (JSON.stringify(old.fingerprints) !== JSON.stringify(item.fingerprints)) throw new Error(`Result mismatch: ${item.name}`);
}
const evidence = {
    date: '2026-12-02', world: 'System', module: 'Customers', policy: '2026-12-02',
    dataset, environment: read('environment-sources'), database: read('database-environment'),
    method: {
        latency: 'Real Laravel HTTP kernel, login, tenant resolver, sessions and permissions; process bootstrap and fixture preparation excluded.',
        interactive_samples: 30, import_samples: 3, complete_export_samples: 1,
        cache: 'Warm local machine; no OS or SQL cache flush. First request kept; cursor setup and explicit correctness reads are warmups.',
        limitations: [
            'Local Windows laptop with other applications and low available RAM; no production SLA.',
            'Baseline rare searches are separate SQL attempts stopped at 5000ms, not complete HTTP percentiles.',
            'Some baseline/after samples overlap functional tests; four diagnostic scans overlap part of document/email after samples. No causal latency percentage is claimed.',
            'Deep cursor start uses a signed test boundary found by an index seek, not OFFSET or a claimed manual traversal of 200000 pages.',
            'The million-row native browser download automation stalled without a file. The real complete authenticated HTTP download succeeded independently; the small native browser download also succeeded.',
        ],
    },
    baseline: before, after, baseline_rare_sql: read('legacy-search-attempts'),
    baseline_export_failed: read('legacy-export-attempt'),
    equivalent_page_fingerprints: equivalent.map(item => item.name),
    export: {generation: generated, verification: read('export-verification'), http_download: read('http-download-result'), filtered: read('filtered-exports'), native_small: read('browser-verification')},
    imports: {rejections: read('import-rejections')},
    cursor_ties: read('cursor-ties'), isolation: read('isolation-result'),
    concurrency: {summary: read('concurrency-result'), readers: [1, 2, 3, 4].map(id => read(`concurrency-reader-${id}`)), export: read('concurrency-export-5')},
    process: read('matrix-after-process'), cleanup: read('cleanup-result'),
    tests: {feature: phpunitSummary('customer-regression-final.log'), unit: phpunitSummary('unit-tests.log'), frontend: {passed: Number(frontendCount[1]), failed: 0}, build: 'Vite production build passed'},
    plans: {
        join_order: read('search-join-order-probe'),
        unicode_pruning: read('pruning-production-13b0818091ab4bb590067903ec11a8085532926ee887dd8738e77d702ff7fa35'),
    },
};
const output = path.join(root, 'docs/backend/system/benchmarks/2026_12_02_customers_scale.json');
fs.writeFileSync(output, JSON.stringify(evidence, null, 2) + '\n');
process.stdout.write(JSON.stringify({output: path.relative(root, output), equivalent_pages: equivalent.length, rows_verified: evidence.export.verification.verified_rows, cleaned_databases: evidence.cleanup.owned_databases_removed}, null, 2));
