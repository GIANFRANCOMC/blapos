<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Requests\System\Purchases\{ReceivePurchaseRequest, StorePurchaseRequest, StoreSupplierRequest};
use App\Http\Requests\System\Sales\{StoreQuotationRequest, StoreSaleDeliveryRequest, StoreSaleRefundRequest, StoreSaleRequest};
use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Warehouses\{StoreInventoryOperationRequest, StoreInventoryTransferRequest, StoreTransferOperationRequest, UpdateStockLevelsRequest};
use Illuminate\Support\Facades\{Schema, Validator};
use Tests\{TestCase};

final class TransactionFormLimitsTest extends TestCase {

    public function test_text_fields_accept_the_published_number_of_unicode_code_points(): void {

        Schema::shouldReceive('hasTable')->with('company_settings')->andReturn(false);

        $cases = [
            ['supplier', StoreSupplierRequest::class, 'name'],
            ['purchase', StorePurchaseRequest::class, 'document_series'],
            ['purchaseReceipt', ReceivePurchaseRequest::class, 'observation'],
            ['sale', StoreSaleRequest::class, 'observation'],
            ['saleDelivery', StoreSaleDeliveryRequest::class, 'observation'],
            ['saleRefund', StoreSaleRefundRequest::class, 'reason'],
            ['quotation', StoreQuotationRequest::class, 'observation'],
            ['inventoryOperation', StoreInventoryOperationRequest::class, 'reason'],
            ['inventoryStock', UpdateStockLevelsRequest::class, 'reason'],
            ['inventoryTransfer', StoreInventoryTransferRequest::class, 'reason'],
            ['inventoryTransferOperation', StoreTransferOperationRequest::class, 'reason'],
        ];

        foreach($cases as [$form, $class, $field]) {
            $request = new $class;
            $definition = SystemFormLimits::forClient($form)['fields'][$field];
            $value = str_repeat('😀', $definition['maxLength']);
            $rules = [$field => $request->rules()[$field]];

            self::assertSame('codePoint', $definition['lengthUnit'], $form);
            self::assertTrue(Validator::make([$field => $value], $rules, $request->messages())->passes(), $form);
            $message = Validator::make([$field => $value.'😀'], $rules, $request->messages())->errors()->first($field);
            self::assertSame(str_replace(':max', (string) $definition['maxLength'], $definition['messages']['maxLength']), $message, $form);
        }

    }

    public function test_nested_supplier_limit_and_transfer_batch_limit_share_the_published_copy(): void {

        Schema::shouldReceive('hasTable')->with('company_settings')->andReturn(false);

        $request = new StoreSupplierRequest;
        $definition = SystemFormLimits::forClient('supplier')['fields']['contacts.*.position'];
        $rules = ['contacts.*.position' => $request->rules()['contacts.*.position']];
        $value = str_repeat('ñ', $definition['maxLength'] + 1);
        $errors = Validator::make(['contacts' => [['position' => $value]]], $rules, $request->messages())->errors();
        self::assertSame(str_replace(':max', (string) $definition['maxLength'], $definition['messages']['maxLength']), $errors->first('contacts.0.position'));

        $request = new StoreInventoryTransferRequest;
        $definition = SystemFormLimits::forClient('inventoryTransfer')['fields']['items'];
        $rules = ['items' => $request->rules()['items']];
        $items = array_fill(0, $definition['maxItems'], []);
        self::assertTrue(Validator::make(['items' => $items], $rules, $request->messages())->passes());
        $items[] = [];
        $errors = Validator::make(['items' => $items], $rules, $request->messages())->errors();
        self::assertSame(str_replace(':max', (string) $definition['maxItems'], $definition['messages']['maxItems']), $errors->first('items'));

    }
}
