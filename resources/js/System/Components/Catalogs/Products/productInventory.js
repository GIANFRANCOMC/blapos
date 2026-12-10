import {sumText} from "../../../../Shared/Numbers.js";
import {fromLevels, stockStatusLabels} from "../../../../Shared/StockStatus.js";

export function productStockTotal(record) {
    return record?.total_stock_quantity ?? sumText((record?.warehouse_items ?? []).map(item => item.quantity));
}

export function inventoryStockStatus(inventory) {

    // Un almacén sin cantidad inicial representa cero existencias, también antes de guardar.
    const quantity = inventory?.initial_stock ?? 0;

    const code = fromLevels(quantity, inventory?.minimum_stock);
    return {code, text: stockStatusLabels()[code]};

}
