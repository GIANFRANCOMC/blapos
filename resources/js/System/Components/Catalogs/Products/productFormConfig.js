export const FORM_TABS = [
    {
        id: "general",
        label: "PRODUCTO",
        description: "Datos y precios",
        icon: "fa-solid fa-box",
        fields: ["internal_code", "barcode", "name", "price", "min_price", "max_price", "currency", "currency_id", "status", "igv_exempt", "price_includes_tax", "description", "categories", "brand", "brand_id"]
    },
    {id: "images", label: "IMÁGENES", description: "Enlaces y portada", icon: "fa-solid fa-image", fields: ["image_urls"]},
    {
        id: "inventory",
        label: "INVENTARIO",
        description: "Stock por almacén",
        icon: "fa-solid fa-warehouse",
        fields: ["inventory"]
    },
    {
        id: "configuration",
        label: "CONFIGURACIÓN",
        description: "Visibilidad y vigencia",
        icon: "fa-solid fa-sliders",
        fields: ["expires_at", "commission_type", "commission_value", "see_my_web", "see_my_web_price"]
    }
];

export const FORM_FIELDS = {
    internal_code: "",
    barcode: "",
    name: "",
    description: "",
    image_urls: [],
    price: "",
    price_includes_tax: true,
    igv_exempt: false,
    expires_at: "",
    commission_type: "none",
    commission_value: "",
    min_price: "",
    max_price: "",
    currency: null,
    categories: [],
    brand: null,
    see_my_web: true,
    see_my_web_price: false,
    inventory: [],
    status: null
};

export const FORM_FIELD_CONFIG = {
    internal_code: {trim: false},
    barcode: {trim: false},
    name: {trim: true},
    description: {normalize: true},
    price: {toNumber: true, minValue: 0},
    price_includes_tax: {toBoolean: true},
    igv_exempt: {toBoolean: true},
    expires_at: {normalize: true},
    commission_value: {toNumber: true, minValue: 0},
    min_price: {toNumber: true, minValue: 0},
    max_price: {toNumber: true, minValue: 0},
    currency: {mapToField: "currency_id"},
    categories: {getArray: {mapTo: "category_id"}},
    brand: {mapToField: "brand_id"},
    see_my_web: {toBoolean: true},
    see_my_web_price: {toBoolean: true},
    status: {getCode: true}
};

export const VALIDATION_RULES = {
    internal_code: {required: true, messages: {required: "Ingresa el código interno o usa Generar."}},
    barcode: {required: true, messages: {required: "Ingresa un código EAN-13 de 13 dígitos o usa Generar."}},
    name: {required: true, messages: {required: "Ingresa el nombre del producto."}},
    description: {required: false},
    price: {required: true, number: true, min: 0, messages: {required: "Ingresa el precio de venta."}},
    price_includes_tax: {required: false},
    igv_exempt: {required: false},
    expires_at: {required: false},
    commission_type: {required: true, messages: {required: "Selecciona un tipo de comisión."}},
    commission_value: {required: false, number: true, min: 0},
    min_price: {required: false, number: true, min: 0},
    max_price: {required: false, number: true, min: 0},
    currency: {required: true, messages: {required: "Selecciona la moneda del precio de venta."}},
    categories: {required: false},
    brand: {required: false},
    see_my_web: {required: false},
    see_my_web_price: {required: false},
    inventory: {required: true},
    status: {required: true, messages: {required: "Selecciona el estado del producto."}}
};

export const ERROR_LABELS = {
    internal_code: "Código interno",
    barcode: "Código de barras",
    name: "Nombre del producto",
    description: "Descripción comercial",
    image_urls: "Imágenes",
    "image_urls.*": "Enlace de imagen",
    price: "Precio de venta",
    price_includes_tax: "Precio incluye IGV",
    igv_exempt: "IGV exonerado",
    expires_at: "Disponible hasta",
    min_price: "Precio mínimo",
    max_price: "Precio máximo",
    currency: "Moneda",
    commission_type: "Comisión",
    commission_value: "Valor de comisión",
    categories: "Categorías",
    brand: "Marca",
    inventory: "Inventario por almacén",
    see_my_web: "Publicar producto",
    see_my_web_price: "Mostrar precio",
    status: "Estado"
};

function calculateEan13CheckDigit(twelveDigits) {

    const sum = twelveDigits
        .split("")
        .reduce((total, digit, index) => total + Number(digit) * (index % 2 === 0 ? 1 : 3), 0);

    return String((10 - (sum % 10)) % 10);

}

export function generateEan13() {

    const randomValue = window.crypto?.getRandomValues
        ? (() => {

            const values = new Uint32Array(1);
            window.crypto.getRandomValues(values);

            return values[0];

        })()
        : Math.floor(Math.random() * 1000000000);

    const body = `200${String(randomValue % 1000000000).padStart(9, "0")}`;

    return `${body}${calculateEan13CheckDigit(body)}`;

}

export function isValidEan13(value) {

    const barcode = String(value ?? "");

    return /^\d{13}$/.test(barcode) && barcode[12] === calculateEan13CheckDigit(barcode.slice(0, 12));

}

export const PRODUCT_TEXTS = {
    filters: {
        filterBy: "Filtrar por",
        search: "Búsqueda"
    },
    actions: {
        search: "Buscar",
        add: "Agregar producto",
        edit: "Editar producto",
        import: "Importar productos",
        download: "Descargar listado en Excel"
    },
    table: {
        ariaLabel: "Listado de productos"
    },
    form: {
        internalCode: "Código interno",
        barcode: "Código de barras",
        name: "Nombre",
        commercialDescription: "Descripción comercial",
        price: "Precio de venta",
        minPrice: "Precio mínimo",
        maxPrice: "Precio máximo",
        expiresAt: "Disponible hasta",
        categories: "Categorías",
        brand: "Marca",
        status: "Estado",
        internalCodeHelp: "Identificador privado que la empresa utiliza para ordenar, buscar y controlar internamente el producto.",
        barcodeHelp: "Código de barras en formato EAN-13 que puede imprimirse en la etiqueta del producto y ser leído por clientes o escáneres.",
        generateInternalCodeTooltip: "Generar y reemplazar por un código interno válido",
        generateBarcodeTooltip: "Generar y reemplazar por un código de barras EAN-13 válido"
    },
    modal: {
        store: "Agregar producto",
        update: "Editar producto",
        save: "Guardar producto"
    }
};
