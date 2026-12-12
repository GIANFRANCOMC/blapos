<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\{DB};
use Tests\Support\{CashRegisterDetailFixture, CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

final class CashRegisterDetailTenantTest extends TestCase {
    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;
    private ?string $loggedSource = null;
    private array $refs = [];

    protected function setUp(): void {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('blapos_testing', config('database.connections.mysql.database'));
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();
        $this->refs = (new CashRegisterDetailFixture)->seed($this->fixture);
    }

    protected function tearDown(): void {
        try {
            $this->fixture?->destroy();
        }finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }

    public function test_scoped_tabs_use_independent_permissions_and_bound_cursors_in_both_tenants(): void {
        $cursors = [];
        foreach(['a', 'b']as$source) {
            $this->login($source, 'operator');
            $refs = $this->refs[$source];
            $register = $refs['history_register_id'];
            $tabs = $this->getJson($this->url($source, '/init-params'))->assertOk()->json('config.tabs');
            $this->assertTabs(['summary' => true, 'history' => true, 'movements' => true], $tabs);
            foreach($this->filters($refs)as$kind => $filter) {
                $query = http_build_query(['filter' => $filter, 'per_page' => 10]);
                $path = '/'.$register.'/'.$kind;
                $first = $this->getJson($this->url($source, $path).'?'.$query)->assertOk()->assertJsonCount(10, 'data.data')->assertJsonPath('data.per_page', 10);
                if($kind === 'sessions')$this->assertSame('Detail admin '.strtoupper($source), $first->json('data.data.0.opened_by.name'));
                elseif($kind === 'movements')$this->assertSame('HIST-QA '.strtoupper($source).' 23', $first->json('data.data.0.reference'));
                else $this->assertSame('HIST-QA '.strtoupper($source).' 23 gasto operativo', $first->json('data.data.0.concept'));
                $expected = $kind === 'sessions' ? $refs['history_ids'] : ($kind === 'movements' ? $refs['income_ids'] : $refs['expense_ids']);
                rsort($expected);
                $this->walk($first, $expected);
                if($source === 'a')$cursors[$kind] = $first->json('data.next_cursor');
                else $this->getJson($this->url($source, $path).'?'.$query.'&cursor='.urlencode($cursors[$kind]))->assertUnprocessable();
                $this->getJson($this->url($source, '/'.$refs['cycle_register_id'].'/'.$kind).'?'.$query.'&cursor='.urlencode($first->json('data.next_cursor')))->assertUnprocessable();
                $changed = $filter;
                $changed['search'] = 'OTRA-QA';
                $this->getJson($this->url($source, $path).'?'.http_build_query(['filter' => $changed, 'cursor' => $first->json('data.next_cursor')]))->assertUnprocessable();
                $this->getJson($this->url($source, $path).'?'.http_build_query(['filter' => $filter + ['cash_register_id' => $refs['cycle_register_id']]]))->assertUnprocessable();
                $this->getJson($this->url($source, '/'.$refs['outsider_register_id'].'/'.$kind).'?'.$query)->assertNotFound();
            }
            $summaryFilter = ['search' => 'HIST-QA', 'status' => 'closed', 'date_from' => now()->subDays(2)->toDateString(), 'date_to' => now()->subDays(2)->toDateString()];
            $summary = $this->getJson($this->url($source, '/'.$register.'/summary').'?'.http_build_query(['filter' => $summaryFilter]))->assertOk()->assertJsonPath('data.session_count', 23);
            $expectedCents = $source === 'b' ? 250800 : 250700;
            $this->assertMoney(230000, $summary->json('data.totals.opening'));
            $this->assertMoney($expectedCents, $summary->json('data.totals.expected'));
            $this->assertMoney($expectedCents, $summary->json('data.totals.counted'));
            $this->assertMoney(0, $summary->json('data.totals.difference'));
            $methodSummary = $this->getJson($this->url($source, '/'.$register.'/summary').'?'.http_build_query(['filter' => $summaryFilter + ['payment_method_id' => $refs['payment_method_id']]]))->assertOk()->assertJsonPath('data.session_count', 23);
            $this->assertMoney(0, $methodSummary->json('data.totals.opening'));
            $this->assertMoney($source === 'b' ? 20800 : 20700, $methodSummary->json('data.totals.expected'));
            $this->assertMoney($source === 'b' ? 20800 : 20700, $methodSummary->json('data.totals.counted'));
            $this->assertMoney(0, $methodSummary->json('data.totals.difference'));
            $this->getJson($this->url($source, '/'.$refs['cycle_register_id'].'/summary').'?'.http_build_query(['filter' => $summaryFilter]))->assertOk()->assertJsonPath('data.session_count', 0);
            $this->getJson($this->url($source, '/'.$refs['outsider_register_id'].'/summary'))->assertNotFound();
            $this->getJson($this->url($source, '/'.$register.'/summary').'?cursor=not-a-summary-cursor')->assertUnprocessable();
            $this->getJson($this->url($source, '/'.$register.'/summary').'?'.http_build_query(['filter' => $summaryFilter + ['cash_register_id' => $refs['cycle_register_id']]]))->assertUnprocessable();
            foreach(['/miscExpenses', '/miscExpenses/initParams', '/miscExpenses/list', '/movements/list', '/summary', '/summary/initParams', '/summary/data'] as $retired) $this->getJson($this->url($source, $retired))->assertNotFound();
            $export = $this->get($this->url($source, '/'.$register.'/movements/export').'?'.http_build_query(['filter' => $this->filters($refs)['movements']]))->assertOk();
            $this->assertStringContainsString('attachment', $export->headers->get('content-disposition'));
            $rows = $this->csvRows($export->streamedContent());
            $this->assertCount(24, $rows);
            foreach(array_slice($rows, 1)as$row) {
                $this->assertSame('Historial '.strtoupper($source), $row[1]);
                $this->assertSame('income', $row[3]);
                $this->assertMoney($source === 'b' && $row[5] === 'HIST-QA B 23' ? 2100 : 2000, $row[7]);
            }
            $global = $this->getJson($this->url($source, '/movements/expenses').'?'.http_build_query(['filter' => ['search' => 'HIST-QA', 'status' => 'active', 'date_from' => now()->subDays(2)->toDateString(), 'date_to' => now()->subDays(2)->toDateString()], 'per_page' => 10]))->assertOk()->assertJsonCount(10, 'data.data');
            $globalIds = [...$refs['expense_ids'], $refs['global_expense_id']];
            rsort($globalIds);
            $this->walk($global, $globalIds, [10, 10, 4]);
            foreach(['historyOnly' => ['summary' => false, 'history' => true, 'movements' => false], 'movementOnly' => ['summary' => false, 'history' => false, 'movements' => true], 'expenseOnly' => ['summary' => false, 'history' => false, 'movements' => true], 'summaryOnly' => ['summary' => true, 'history' => false, 'movements' => false]]as$actor => $expectedTabs) {
                $this->login($source, $actor);
                $before = $this->snapshot();
                $config = $this->getJson($this->url($source, '/init-params'))->assertOk();
                $this->assertTabs($expectedTabs, $config->json('config.tabs'));
                $this->assertSame($actor === 'historyOnly', $config->json('config.actions.view'));
                $this->assertSame($actor === 'historyOnly', $config->json('config.actions.operate'));
                $directory = $this->getJson($this->url($source, '/list'))->assertOk()->assertJsonCount(2, 'data');
                if($actor !== 'historyOnly')foreach($directory->json('data')as$row)foreach(['open_session', 'is_open', 'current_amount']as$key)$this->assertArrayNotHasKey($key, $row);
                foreach(['summary' => 'summary', 'sessions' => 'history', 'movements' => 'ledger', 'movements/expenses' => 'expenses']as$kind => $tab) {
                    foreach(['', '/init-params']as$suffix) {
                        $response = $this->getJson($this->url($source, '/'.$register.'/'.$kind.$suffix));
                        if(in_array($tab, ['ledger', 'expenses'], true) ? $config->json('config.movementSources.'.$tab) : $expectedTabs[$tab])$response->assertOk();
                        else$response->assertForbidden();
                    }
                }
                $this->postJson($this->url($source, '/'.$register.'/movements'), [])->assertStatus($actor === 'movementOnly' ? 422 : 403);
                $this->postJson($this->url($source, '/'.$register.'/movements/expenses'), [])->assertStatus($actor === 'expenseOnly' ? 422 : 403);
                $this->patchJson($this->url($source, '/'.$register.'/movements/expenses/'.$refs['expense_ids'][0].'/cancel'), [])->assertStatus($actor === 'expenseOnly' ? 422 : 403);
                $this->getJson($this->url($source, '/'.$register.'/movements/export'))->assertStatus($actor === 'movementOnly' ? 200 : 403);
                $this->assertSame($before, $this->snapshot());
            }
        }
    }

    public function test_scoped_financial_writes_export_and_cancel_keep_path_authority_and_exact_amounts(): void {
        $completed = [];
        foreach(['a', 'b']as$source) {
            $this->login($source, 'operator');
            $refs = $this->refs[$source];
            $register = $refs['cycle_register_id'];
            $prefix = '/'.$register;
            $session = (int) $this->postJson($this->url($source, '/sessions/open'), ['cash_register_id' => $register, 'opening_amount' => '100.00'])->assertOk()->json('data.id');
            $summaryUrl = $this->url($source, $prefix.'/summary').'?'.http_build_query(['filter' => ['date_from' => now()->toDateString(), 'date_to' => now()->toDateString()]]);
            $this->assertMoney(10000, $this->getJson($summaryUrl)->assertOk()->assertJsonPath('data.session_count', 1)->json('data.totals.expected'));
            $params = $this->getJson($this->url($source, $prefix.'/movements/init-params'))->assertOk();
            $this->assertSame($session, $params->json('data.openSession.id'));
            $before = $this->snapshot();
            $this->postJson($this->url($source, '/'.$refs['history_register_id'].'/movements'), ['cash_session_id' => $session, 'movement_type' => 'income', 'amount' => '1.00'])->assertUnprocessable();
            $this->postJson($this->url($source, '/'.$refs['history_register_id'].'/movements/expenses'), $this->expense($refs, $session))->assertUnprocessable();
            $this->postJson($this->url($source, '/'.$refs['outsider_register_id'].'/movements'), ['cash_session_id' => $session, 'movement_type' => 'income', 'amount' => '1.00'])->assertNotFound();
            $this->assertSame($before, $this->snapshot());
            foreach([['income', '25.75', 2575], ['expense', '10.25', -1025]]as[$type,$amount,$cents]) {
                $id = $this->postJson($this->url($source, $prefix.'/movements'), ['cash_session_id' => $session, 'payment_method_id' => $refs['payment_method_id'], 'movement_type' => $type, 'amount' => $amount, 'reference' => 'CYCLE-SCOPED '.strtoupper($source).' '.$type])->assertOk()->assertJsonPath('bool', true)->json('data.id');
                $this->assertMoney($cents, DB::table('cash_movements')->where('id', $id)->value('amount'));
            }
            $expense = (int) $this->postJson($this->url($source, $prefix.'/movements/expenses'), $this->expense($refs, $session))->assertCreated()->assertJsonPath('bool', true)->json('data.id');
            $this->assertMoney(10300, $this->getJson($summaryUrl)->assertOk()->json('data.totals.expected'));
            $this->assertMoney(10300, $this->getJson($this->url($source, '/sessions/'.$session.'/close-preview'))->assertOk()->json('data.expected_amount'));
            $before = $this->snapshot();
            $this->patchJson($this->url($source, '/'.$refs['history_register_id'].'/movements/expenses/'.$expense.'/cancel'), [])->assertNotFound();
            $this->patchJson($this->url($source, $prefix.'/movements/expenses/'.$refs['global_expense_id'].'/cancel'), [])->assertNotFound();
            $this->assertSame($before, $this->snapshot());
            $this->patchJson($this->url($source, $prefix.'/movements/expenses/'.$expense.'/cancel'), [])->assertOk()->assertJsonPath('data.status', 'canceled');
            $this->assertMoney(11550, $this->getJson($summaryUrl)->assertOk()->json('data.totals.expected'));
            $this->assertMoney(11550, $this->getJson($this->url($source, '/sessions/'.$session.'/close-preview'))->assertOk()->json('data.expected_amount'));
            $csv = $this->get($this->url($source, $prefix.'/movements/export').'?'.http_build_query(['filter' => ['movement_type' => 'income', 'date_from' => now()->toDateString(), 'date_to' => now()->toDateString()]]))->assertOk()->streamedContent();
            $rows = $this->csvRows($csv);
            $this->assertCount(2, $rows);
            $this->assertSame('Ciclo financiero '.strtoupper($source), $rows[1][1]);
            $this->assertMoney(2575, $rows[1][7]);
            $this->postJson($this->url($source, '/sessions/close'), ['cash_session_id' => $session, 'payments' => [['payment_method_id' => null, 'counted_amount' => '100.00'], ['payment_method_id' => $refs['payment_method_id'], 'counted_amount' => '15.50']]])->assertOk()->assertJsonPath('data.status', 'closed');
            $stored = DB::table('cash_sessions')->where('id', $session)->sole();
            $closedSummary = $this->getJson($summaryUrl)->assertOk();
            $this->assertMoney(11550, $closedSummary->json('data.totals.expected'));
            $this->assertMoney(11550, $closedSummary->json('data.totals.counted'));
            $this->assertMoney(0, $closedSummary->json('data.totals.difference'));
            $this->assertMoney(11550, $stored->expected_amount);
            $this->assertMoney(11550, $stored->counted_amount);
            $this->assertMoney(0, $stored->difference_amount);
            $this->assertSame(5, DB::table('cash_movements')->where('cash_session_id', $session)->count());
            $this->assertSame('canceled', DB::table('cash_movements')->where('origin_type', 'misc_expense')->where('origin_id', $expense)->value('status'));
            $before = $this->snapshot();
            $this->postJson($this->url($source, $prefix.'/movements'), ['cash_session_id' => $session, 'movement_type' => 'income', 'amount' => '1.00'])->assertUnprocessable();
            $this->postJson($this->url($source, $prefix.'/movements/expenses'), $this->expense($refs, $session))->assertUnprocessable();
            $this->assertSame($before, $this->snapshot());
            $completed[$source] = $before;
        }
        foreach($completed as$source => $expected) {
            $this->fixture->connect($source);
            $this->assertSame($expected, $this->snapshot());
        }
    }

    private function walk($first, array $expected, array $sizes = [10, 10, 3]): void {
        $pages = [$first];
        while($pages[array_key_last($pages)]->json('data.next_page_url')) {
            auth('web')->forgetUser();
            $pages[] = $this->getJson($pages[array_key_last($pages)]->json('data.next_page_url'))->assertOk();
            if(count($pages) > 3)$this->fail('Expected exactly three finite synthetic pages.');
        }
        $this->assertSame($sizes, array_map(static fn($page) => count($page->json('data.data')), $pages));
        $actual = array_merge(...array_map(static fn($page) => array_column($page->json('data.data'), 'id'), $pages));
        $this->assertSame($expected, $actual);
        $last = $pages[2];
        foreach([1, 0]as$index) {
            auth('web')->forgetUser();
            $last = $this->getJson($last->json('data.prev_page_url'))->assertOk();
            $this->assertSame(array_column($pages[$index]->json('data.data'), 'id'), array_column($last->json('data.data'), 'id'));
        }
    }
    private function filters(array $refs): array {
        $dates = ['date_from' => now()->subDays(2)->toDateString(), 'date_to' => now()->subDays(2)->toDateString()];

        return['sessions' => $dates + ['search' => 'HIST-QA', 'status' => 'closed', 'payment_method_id' => $refs['payment_method_id']], 'movements' => $dates + ['search' => 'HIST-QA', 'movement_type' => 'income', 'payment_method_id' => $refs['payment_method_id']], 'movements/expenses' => $dates + ['search' => 'HIST-QA', 'status' => 'active']];
    }
    private function assertTabs(array $expected, mixed $actual): void {
        $this->assertIsArray($actual);
        $this->assertCount(3, $actual);
        foreach($expected as $key => $value) {
            $this->assertArrayHasKey($key, $actual);
            $this->assertSame($value, $actual[$key]);
        }
    }
    private function expense(array $refs, int $session): array {
        return['cash_session_id' => $session, 'payment_method_id' => $refs['payment_method_id'], 'currency_id' => $refs['currency_id'], 'expense_date' => now()->toDateString(), 'concept' => 'CYCLE-SCOPED expense', 'amount' => '12.50'];
    }
    private function login(string $source, string $actor): void {
        if($this->loggedSource !== null) {
            auth('web')->forgetUser();
            $this->post($this->fixture->url($this->loggedSource, '/logout'))->assertRedirect();
        }auth('web')->forgetUser();
        $this->post($this->fixture->url($source, '/login'), ['email' => $actor.'@example.test', 'password' => 'password'])->assertRedirect();
        $this->loggedSource = $source;
    }
    private function url(string $source, string $suffix): string {
        auth('web')->forgetUser();

        return$this->fixture->url($source, '/cash-registers'.$suffix);
    }
    private function snapshot(): array {
        $rows = [];
        foreach(['cash_sessions', 'cash_movements', 'misc_expenses', 'cash_session_payments', 'cash_session_inventory_counts']as$table)$rows[$table] = DB::table($table)->orderBy('id')->get()->map(static fn($row) => (array) $row)->all();

        return$rows;
    }
    private function csvRows(string $csv): array {
        return array_map(static fn($line) => str_getcsv($line, ';'), array_values(array_filter(preg_split('/\r?\n/', ltrim($csv, "\xEF\xBB\xBF")), static fn($line) => $line !== '')));
    }
    private function assertMoney(int $expected, mixed $value): void {
        $this->assertMatchesRegularExpression('/\A-?[0-9]+(?:\.[0-9]+)?\z/D', (string) $value);
        $negative = str_starts_with((string) $value, '-');
        [$whole,$fraction] = array_pad(explode('.', ltrim((string) $value, '-'), 2), 2, '');
        $this->assertSame('', trim(substr($fraction, 2), '0'));
        $this->assertSame($expected, ($negative ? -1 : 1) * ((int) $whole * 100 + (int) substr(str_pad($fraction, 2, '0'), 0, 2)));
    }
}
