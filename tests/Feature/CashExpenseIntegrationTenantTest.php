<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\{DB};
use Tests\Support\{CashExpenseIntegrationFixture, CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

final class CashExpenseIntegrationTenantTest extends TestCase {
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
        $this->refs = (new CashExpenseIntegrationFixture)->seed($this->fixture);
    }

    protected function tearDown(): void {
        try {
            $this->fixture?->destroy();
        }finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }

    public function test_integrated_sources_keep_permissions_filters_cursor_detail_and_tenant_boundaries(): void {
        $previousCursors = [];
        foreach(['a', 'b'] as $source) {
            $this->login($source, 'operator');
            $refs = $this->refs[$source];
            $register = $refs['history_register_id'];
            $configuration = $this->getJson($this->url($source, '/init-params'))->assertOk();
            $this->assertSame(['summary' => true, 'history' => true, 'movements' => true], $configuration->json('config.tabs'));
            $this->assertSame(['ledger' => true, 'expenses' => true], $configuration->json('config.movementSources'));
            $html = $this->get($this->url($source, ''))->assertOk();
            $html->assertDontSee('href="'.$this->url($source, '/miscExpenses').'"', false);
            foreach(['/miscExpenses', '/miscExpenses/list', '/miscExpenses/initParams', '/'.$register.'/miscExpenses'] as $retired) $this->getJson($this->url($source, $retired))->assertNotFound();

            $dates = ['date_from' => $refs['filter_day'], 'date_to' => $refs['filter_day']];
            $filters = [
                'ledger' => $dates + ['search' => 'HIST-QA', 'movement_type' => 'income', 'payment_method_id' => $refs['payment_method_id']],
                'expenses' => $dates + ['search' => 'HIST-QA', 'status' => 'active'],
            ];
            foreach(['ledger' => '/movements', 'expenses' => '/movements/expenses'] as $kind => $path) {
                $query = http_build_query(['filter' => $filters[$kind], 'per_page' => 10]);
                $first = $this->getJson($this->url($source, $path).'?'.$query)->assertOk()->assertJsonPath('data.pagination_type', 'cursor')->assertJsonCount(10, 'data.data');
                $expected = $kind === 'ledger' ? $refs['income_ids'] : $refs['global_active_matching_expense_ids'];
                rsort($expected);
                $this->walk($first, $expected, $kind === 'ledger' ? [10, 10, 3] : [10, 10, 4]);
                if($source === 'a') $previousCursors[$kind] = $first->json('data.next_cursor');
                else $this->getJson($this->url($source, $path).'?'.$query.'&cursor='.urlencode($previousCursors[$kind]))->assertUnprocessable();
                $different = $filters[$kind];
                $different['search'] = 'Otro término 李';
                $this->getJson($this->url($source, $path).'?'.http_build_query(['filter' => $different, 'cursor' => $first->json('data.next_cursor')]))->assertUnprocessable();
                $this->getJson($this->url($source, $path).'?'.$query.'&page=2')->assertUnprocessable();
                $this->assertArrayNotHasKey('total', $first->json('data'));
                $this->assertArrayNotHasKey('last_page', $first->json('data'));
                $otherPath = $kind === 'ledger' ? '/movements/expenses' : '/movements';
                $otherFilter = $kind === 'ledger' ? $filters['expenses'] : $filters['ledger'];
                $this->getJson($this->url($source, $otherPath).'?'.http_build_query(['filter' => $otherFilter, 'cursor' => $first->json('data.next_cursor')]))->assertUnprocessable();
            }

            $unlinked = $this->getJson($this->url($source, '/movements/expenses').'?'.http_build_query(['filter' => $filters['expenses'] + ['cash_source' => 'unlinked']]))->assertOk()->assertJsonCount(1, 'data.data');
            $this->assertSame($refs['global_expense_id'], (int) $unlinked->json('data.data.0.id'));
            $this->assertNull($unlinked->json('data.data.0.cash_session_id'));
            $linked = $this->getJson($this->url($source, '/movements/expenses').'?'.http_build_query(['filter' => $filters['expenses'] + ['cash_source' => 'register']]))->assertOk();
            $this->assertNotContains($refs['global_expense_id'], array_map('intval', array_column($linked->json('data.data'), 'id')));
            $this->getJson($this->url($source, '/movements/expenses/'.$refs['outside_global_expense_id']))->assertNotFound();
            $detail = $this->getJson($this->url($source, '/movements/expenses/'.$refs['global_expense_id']))->assertOk()->assertJsonPath('data.status', 'active');
            $this->assertSame('HIST-QA gasto sin sesión '.strtoupper($source), $detail->json('data.concept'));
            $this->assertSame($refs['admin']['id'], (int) $detail->json('data.created_by'));
            $this->assertNotEmpty($detail->json('data.created_at'));
            $canceledDetail = $this->getJson($this->url($source, '/movements/expenses/'.$refs['canceled_global_expense_id']))->assertOk()->assertJsonPath('data.status', 'canceled');
            $this->assertSame($refs['admin']['id'], (int) $canceledDetail->json('data.canceled_by'));
            $this->assertNotEmpty($canceledDetail->json('data.canceled_at'));
            $scoped = $this->getJson($this->url($source, '/'.$register.'/movements/expenses').'?'.http_build_query(['filter' => $filters['expenses']]))->assertOk();
            $this->walk($scoped, array_reverse($refs['expense_ids']), [10, 10, 3]);
            $this->getJson($this->url($source, '/'.$register.'/movements/expenses/'.$refs['global_expense_id']))->assertNotFound();
            $this->getJson($this->url($source, '/'.$register.'/movements/expenses').'?cash_source=unlinked')->assertUnprocessable()->assertJsonValidationErrors('cash_source');
            $this->getJson($this->url($source, '/'.$refs['outsider_register_id'].'/movements/expenses'))->assertNotFound();

            $before = $this->snapshot();
            $this->login($source, 'expenseOnly');
            $params = $this->getJson($this->url($source, '/init-params'))->assertOk();
            $this->assertFalse($params->json('config.actions.view'));
            $this->assertSame(['registers' => false, 'movements' => true], $params->json('config.workspace'));
            $this->assertSame(['ledger' => false, 'expenses' => true], $params->json('config.movementSources'));
            $this->assertSame(['summary' => false, 'history' => false, 'movements' => true], $params->json('config.tabs'));
            $directory = $this->getJson($this->url($source, '/list'))->assertOk();
            foreach($directory->json('data') as $row) foreach(['is_open', 'current_amount', 'open_session'] as $privateKey) $this->assertArrayNotHasKey($privateKey, $row);
            $this->getJson($this->url($source, '/movements'))->assertForbidden();
            $this->getJson($this->url($source, '/movements/expenses'))->assertOk();
            $options = $this->getJson($this->url($source, '/movements/expenses/init-params'))->assertOk()->json('data');
            $this->assertSame(['create' => true, 'operate' => true], $options['actions']);
            foreach(['cashSessions', 'currencies', 'categories', 'users'] as $formReference) $this->assertArrayHasKey($formReference, $options);
            $this->postJson($this->url($source, '/movements/expenses'), [])->assertUnprocessable();
            $this->patchJson($this->url($source, '/movements/expenses/'.$refs['global_expense_id'].'/cancel'), ['branch_id' => $refs['branch_id']])
                ->assertUnprocessable()->assertJsonValidationErrors('branch_id');
            $this->getJson($this->url($source, '/movements/export'))->assertForbidden();

            $this->login($source, 'movementManager');
            $params = $this->getJson($this->url($source, '/init-params'))->assertOk();
            $this->assertSame(['ledger' => true, 'expenses' => false], $params->json('config.movementSources'));
            $this->getJson($this->url($source, '/movements'))->assertOk();
            $this->getJson($this->url($source, '/movements/expenses'))->assertForbidden();
            $this->getJson($this->url($source, '/movements/expenses/'.$refs['global_expense_id']))->assertForbidden();
            $this->postJson($this->url($source, '/movements/expenses'), [])->assertForbidden();
            $this->assertSame($before, $this->snapshot());
        }
    }

    public function test_linked_and_unlinked_expenses_write_once_and_preserve_exact_balances_and_trace(): void {
        $completed = [];
        foreach(['a', 'b'] as $source) {
            $this->login($source, 'operator');
            $refs = $this->refs[$source];
            $register = $refs['cycle_register_id'];
            $session = (int) $this->postJson($this->url($source, '/sessions/open'), ['cash_register_id' => $register, 'opening_amount' => '100.00'])->assertOk()->json('data.id');
            foreach([['income', '25.75'], ['expense', '10.25']] as [$type, $amount]) $this->postJson($this->url($source, '/movements'), ['cash_session_id' => $session, 'payment_method_id' => $refs['payment_method_id'], 'movement_type' => $type, 'amount' => $amount, 'reference' => 'INTEGRATION '.strtoupper($source).' '.$type])->assertSuccessful();
            $this->login($source, 'expenseManager');
            $this->getJson($this->url($source, '/movements'))->assertForbidden();
            $options = $this->getJson($this->url($source, '/movements/expenses/init-params'))->assertOk()->json('data');
            $this->assertContains($session, array_map('intval', array_column($options['cashSessions'], 'id')));
            $linkedPayload = $this->expense($refs, '12.50') + ['cash_source' => 'register', 'cash_session_id' => $session];
            $linked = (int) $this->postJson($this->url($source, '/movements/expenses'), $linkedPayload)->assertCreated()->json('data.id');
            $this->assertSame(1, DB::table('cash_movements')->where('origin_type', 'misc_expense')->where('origin_id', $linked)->count());
            $movement = DB::table('cash_movements')->where('origin_type', 'misc_expense')->where('origin_id', $linked)->sole();
            $this->assertSame($session, (int) $movement->cash_session_id);
            $this->assertMoney(-1250, $movement->amount);
            $this->assertSame($refs['users']['expenseManager']['id'], (int) $movement->created_by);
            $stored = DB::table('misc_expenses')->where('id', $linked)->sole();
            $this->assertSame($refs['branch_id'], (int) $stored->branch_id);
            $this->assertSame($refs['users']['expenseManager']['id'], (int) $stored->created_by);
            $this->assertNotNull($stored->created_at);

            $before = $this->snapshot();
            $this->postJson($this->url($source, '/movements/expenses'), $this->expense($refs, '9.00') + ['cash_source' => 'unlinked', 'cash_session_id' => $session])->assertUnprocessable();
            $this->postJson($this->url($source, '/movements/expenses'), $this->expense($refs, '9.00') + ['cash_source' => 'register'])->assertUnprocessable();
            $this->postJson($this->url($source, '/movements/expenses'), $this->expense($refs, '9.00'))->assertUnprocessable();
            $this->postJson($this->url($source, '/movements/expenses'), $this->expense($refs, '9.00') + ['cash_source' => 'unlinked', 'branch_id' => $refs['restricted_branch_id']])->assertForbidden();
            $this->assertSame($before, $this->snapshot());
            $without = (int) $this->postJson($this->url($source, '/movements/expenses'), $this->expense($refs, '9.00') + ['cash_source' => 'unlinked', 'branch_id' => $refs['branch_id']])->assertCreated()->json('data.id');
            $this->assertNull(DB::table('misc_expenses')->where('id', $without)->value('cash_session_id'));
            $this->assertSame(0, DB::table('cash_movements')->where('origin_type', 'misc_expense')->where('origin_id', $without)->count());
            $detail = $this->getJson($this->url($source, '/movements/expenses/'.$without))->assertOk();
            $this->assertSame($refs['users']['expenseManager']['id'], (int) $detail->json('data.created_by'));
            $this->getJson($this->url($source, '/'.$register.'/movements/expenses/'.$without))->assertNotFound();
            $this->patchJson($this->url($source, '/movements/expenses/'.$without.'/cancel'), [])->assertOk()->assertJsonPath('data.status', 'canceled');
            $this->assertSame(0, DB::table('cash_movements')->where('origin_type', 'misc_expense')->where('origin_id', $without)->count());

            $this->login($source, 'operator');
            $this->assertMoney(10300, $this->getJson($this->url($source, '/sessions/'.$session.'/close-preview'))->assertOk()->json('data.expected_amount'));
            $expenseLedger = $this->getJson($this->url($source, '/'.$register.'/movements').'?'.http_build_query(['filter' => ['movement_type' => 'expense', 'search' => 'INTEGRATION expense']]))->assertOk()->json('data.data');
            $this->assertCount(1, $expenseLedger);
            $this->assertSame('misc_expense', $expenseLedger[0]['origin_type']);
            $this->assertSame($linked, (int) $expenseLedger[0]['origin_id']);
            $this->patchJson($this->url($source, '/'.$register.'/movements/expenses/'.$linked.'/cancel'), [])->assertOk()->assertJsonPath('data.status', 'canceled');
            $this->assertMoney(11550, $this->getJson($this->url($source, '/sessions/'.$session.'/close-preview'))->assertOk()->json('data.expected_amount'));
            $canceled = $this->getJson($this->url($source, '/movements/expenses/'.$linked))->assertOk()->json('data');
            $this->assertSame($refs['users']['expenseManager']['id'], (int) $canceled['created_by']);
            $this->assertSame($refs['users']['operator']['id'], (int) $canceled['canceled_by']);
            $this->assertNotEmpty($canceled['canceled_at']);
            $this->assertSame('canceled', DB::table('cash_movements')->where('id', $movement->id)->value('status'));
            $this->postJson($this->url($source, '/sessions/close'), ['cash_session_id' => $session, 'payments' => [['payment_method_id' => null, 'counted_amount' => '100.00'], ['payment_method_id' => $refs['payment_method_id'], 'counted_amount' => '15.50']]])->assertOk()->assertJsonPath('data.status', 'closed');
            $closed = DB::table('cash_sessions')->where('id', $session)->sole();
            $this->assertMoney(11550, $closed->expected_amount);
            $this->assertMoney(11550, $closed->counted_amount);
            $this->assertMoney(0, $closed->difference_amount);
            $this->assertSame(5, DB::table('cash_movements')->where('cash_session_id', $session)->count());
            $before = $this->snapshot();
            $this->postJson($this->url($source, '/movements/expenses'), $linkedPayload)->assertUnprocessable();
            $this->patchJson($this->url($source, '/movements/expenses/'.$linked.'/cancel'), [])->assertUnprocessable();
            $this->assertSame($before, $this->snapshot());
            $completed[$source] = $before;
        }
        foreach($completed as $source => $expected) {
            $this->fixture->connect($source);
            $this->assertSame($expected, $this->snapshot());
        }
    }

    private function walk($first, array $expected, array $sizes): void {
        $pages = [$first];
        while($pages[array_key_last($pages)]->json('data.next_page_url')) {
            auth('web')->forgetUser();
            $pages[] = $this->getJson($pages[array_key_last($pages)]->json('data.next_page_url'))->assertOk();
            if(count($pages) > count($sizes)) $this->fail('Unexpected synthetic cursor page.');
        }
        $this->assertSame($sizes, array_map(static fn($page) => count($page->json('data.data')), $pages));
        $ids = array_map('intval', array_merge(...array_map(static fn($page) => array_column($page->json('data.data'), 'id'), $pages)));
        $this->assertSame($expected, $ids);
        $last = $pages[array_key_last($pages)];
        for($index = count($pages) - 2; $index >= 0; $index--) {
            auth('web')->forgetUser();
            $last = $this->getJson($last->json('data.prev_page_url'))->assertOk();
            $this->assertSame(array_column($pages[$index]->json('data.data'), 'id'), array_column($last->json('data.data'), 'id'));
        }
    }

    private function expense(array $refs, string $amount): array {
        return ['payment_method_id' => $refs['payment_method_id'], 'currency_id' => $refs['currency_id'], 'expense_date' => $refs['cycle_day'], 'concept' => 'INTEGRATION expense '.strtoupper($refs['slug']), 'amount' => $amount, 'observation' => 'Trazabilidad de prueba 李'];
    }

    private function login(string $source, string $actor): void {
        if($this->loggedSource !== null) {
            auth('web')->forgetUser();
            $this->post($this->fixture->url($this->loggedSource, '/logout'))->assertRedirect();
        }
        auth('web')->forgetUser();
        $this->post($this->fixture->url($source, '/login'), ['email' => $actor.'@example.test', 'password' => 'password'])->assertRedirect();
        $this->loggedSource = $source;
    }

    private function url(string $source, string $suffix): string {
        auth('web')->forgetUser();

        return $this->fixture->url($source, '/cash-registers'.$suffix);
    }

    private function snapshot(): array {
        $result = [];
        foreach(['cash_sessions', 'cash_movements', 'misc_expenses', 'cash_session_payments', 'cash_session_inventory_counts'] as $table) $result[$table] = DB::table($table)->orderBy('id')->get()->map(static fn($row) => (array) $row)->all();

        return $result;
    }

    private function assertMoney(int $expected, mixed $value): void {
        $this->assertMatchesRegularExpression('/\A-?[0-9]+(?:\.[0-9]+)?\z/D', (string) $value);
        $negative = str_starts_with((string) $value, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim((string) $value, '-'), 2), 2, '');
        $this->assertSame('', trim(substr($fraction, 2), '0'));
        $this->assertSame($expected, ($negative ? -1 : 1) * ((int) $whole * 100 + (int) substr(str_pad($fraction, 2, '0'), 0, 2)));
    }
}
