import assert from "node:assert/strict";
import test from "node:test";
import {masterDataRecordPresentation, settingValueLabel} from "../../resources/js/System/Pages/General/master_data/masterDataPresentation.js";

test("Configuraciones muestra su nombre en español y separa el valor del tipo", () => {
    const setting = {
        group: "customer_attendance",
        key: "allow_automatic_checkout",
        description: "Permite cerrar una asistencia con otra lectura.",
        value: "false",
        value_type: "boolean"
    };
    const labels = {"customer_attendance.allow_automatic_checkout": "Salida automática de clientes"};

    assert.deepEqual(masterDataRecordPresentation("company-settings", setting, labels), {
        title: "Salida automática de clientes",
        description: setting.description,
        reference: "",
        value: "No",
        details: ["Booleano"]
    });
    assert.equal(setting.value, "false");
});

test("Una configuración personalizada conserva el identificador y el valor exactos", () => {
    assert.deepEqual(masterDataRecordPresentation("company-settings", {
        group: "personalizado", key: "horario_especial", value: "07:30", value_type: "string"
    }), {
        title: "Horario especial",
        description: "",
        reference: "personalizado.horario_especial",
        value: "07:30",
        details: ["Texto"]
    });
});

test("Los valores conocidos de operación tienen etiqueta y se conserva el texto libre", () => {
    assert.equal(settingValueLabel({group: "inventory", key: "valuation_method", value: "weighted_average", value_type: "string"}), "Promedio ponderado");
    assert.equal(settingValueLabel({group: "customer_attendance", key: "daily_limit_scope", value: "branch", value_type: "string"}), "Por sucursal");
    assert.equal(settingValueLabel({group: "sales", key: "default_payment_modality", value: "cash_on_delivery", value_type: "string"}), "Pago contra entrega");
    assert.equal(settingValueLabel({group: "personalizado", key: "valor", value: "branch", value_type: "string"}), "branch");
    assert.equal(settingValueLabel({value: 0, value_type: "integer"}), "0");
    assert.equal(settingValueLabel({value: null, value_type: "string"}), "Sin valor");
});

test("Automáticos, tributos y métodos de pago mantienen atributos en líneas independientes", () => {
    const automatic = masterDataRecordPresentation("automatic", {
        code: "menu_favorites", name: "Accesos favoritos", condition_label: "Mis favoritos activo", source: "Módulos del tenant", value: true
    });
    assert.equal(automatic.value, "Sí");
    assert.equal(automatic.reference, "");
    assert.deepEqual(automatic.details, ["Mis favoritos activo", "Módulos del tenant"]);

    const tax = masterDataRecordPresentation("taxes", {
        name: "IGV", code: "1000", rate: "18", calculation_type: "percentage", operation_type: "addition", scope: "sale", is_required: true
    });
    assert.equal(tax.value, "18%");
    assert.equal(tax.reference, "1000");
    assert.deepEqual(tax.details, ["Ventas", "Suma", "Obligatorio"]);

    const payment = masterDataRecordPresentation("payment-methods", {
        name: "Transferencia", code: "TRF", scope: "both", requires_reference: true, sunat_code: "003"
    });
    assert.equal(payment.value, "Ventas y compras");
    assert.deepEqual(payment.details, ["Requiere referencia", "Código SUNAT 003"]);
});

test("Documentos y monedas muestran los datos propios de su recurso", () => {
    const identity = masterDataRecordPresentation("identity-documents", {
        name: "Documento Nacional de Identidad", code: "dni", min_length: 8, max_length: 8, is_searchable: true
    });
    assert.equal(identity.value, "8 caracteres");
    assert.deepEqual(identity.details, ["Permite consulta externa"]);

    const document = masterDataRecordPresentation("document-types", {name: "Factura", code: "01"});
    assert.equal(document.value, "01");
    assert.equal(document.reference, "");

    const currency = masterDataRecordPresentation("currencies", {code: "PEN", sign: "S/", singular_name: "Sol", plural_name: "Soles"});
    assert.equal(currency.title, "Sol");
    assert.equal(currency.reference, "PEN");
    assert.equal(currency.value, "S/");
    assert.deepEqual(currency.details, ["Soles"]);
});
