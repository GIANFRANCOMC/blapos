import {projectFormValidationContract} from "../../../../Shared/FormValidationContract.js";

const baseFields = ["item_id", "yield_quantity", "waste_percentage", "preparation_notes", "status", "components", "toppings", "options"];
const ingredientFields = ["item_id", "quantity", "waste_percentage"];
const additionalFields = {
    toppings: ["name", "description", "price", "max_quantity", "currency_id", "components"],
    options: ["name", "description", "max_portions", "components"]
};

const expandPath = (path, indexes) => {
    let position = 0;
    return path.replace(/\*/g, () => String(indexes[position++]));
};

export function recipeValidationProjection(contract, payload = {}) {
    const requiredPatterns = [...baseFields, ...ingredientFields.map(field => `components.*.${field}`)];
    for(const [collection, fields] of Object.entries(additionalFields)) {
        requiredPatterns.push(...fields.map(field => `${collection}.*.${field}`));
        requiredPatterns.push(...ingredientFields.map(field => `${collection}.*.components.*.${field}`));
    }
    const projection = {expectedFields: [], values: {}, contract: {version: contract?.version, fields: {}}};
    if(requiredPatterns.some(field => !contract?.fields?.[field])) {
        return projectFormValidationContract({expectedFields: baseFields});
    }
    const add = (pattern, value, indexes = []) => {
        const path = expandPath(pattern, indexes);
        const definition = contract.fields[pattern];
        const requiredWith = definition.requiredWith?.map(field => expandPath(field, indexes));
        projection.contract.fields[path] = {...definition, ...(requiredWith ? {requiredWith} : {})};
        projection.values[path] = value;
        projection.expectedFields.push(path);
    };
    const addIngredients = (rows, prefix, indexes = []) => {
        rows.forEach((row, index) => ingredientFields.forEach(field => add(`${prefix}.*.${field}`, row[field], [...indexes, index])));
    };
    baseFields.forEach(field => add(field, payload[field]));
    addIngredients(payload.components ?? [], "components");
    for(const [collection, fields] of Object.entries(additionalFields)) {
        (payload[collection] ?? []).forEach((row, index) => {
            fields.forEach(field => add(`${collection}.*.${field}`, row[field], [index]));
            addIngredients(row.components ?? [], `${collection}.*.components`, [index]);
        });
    }
    const result = projectFormValidationContract(projection);
    return {...result, values: result.normalize?.(projection.values) ?? {}};
}

export const recipeValidationLabels = {
    item_id: "Producto o platillo", yield_quantity: "Rendimiento", waste_percentage: "Merma (%)",
    status: "Estado", preparation_notes: "Notas operativas", components: "Insumos", toppings: "Extras", options: "Sabores",
    "components.*.item_id": "Insumo", "components.*.quantity": "Cantidad de insumo", "components.*.waste_percentage": "Merma del insumo (%)",
    "toppings.*.name": "Nombre del extra", "toppings.*.description": "Descripción del extra", "toppings.*.price": "Precio del extra",
    "toppings.*.currency_id": "Moneda del extra", "toppings.*.max_quantity": "Cantidad máxima del extra", "toppings.*.components": "Insumos del extra",
    "toppings.*.components.*.item_id": "Insumo del extra", "toppings.*.components.*.quantity": "Cantidad de insumo",
    "toppings.*.components.*.waste_percentage": "Merma del insumo (%)",
    "options.*.name": "Nombre del sabor", "options.*.description": "Descripción del sabor", "options.*.max_portions": "Porciones máximas del sabor",
    "options.*.components": "Insumos del sabor", "options.*.components.*.item_id": "Insumo del sabor",
    "options.*.components.*.quantity": "Cantidad de insumo", "options.*.components.*.waste_percentage": "Merma del insumo (%)",
    image_urls: "Imágenes", "image_urls.*": "Enlace de imagen"
};
