import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";

const source = readFileSync(new URL("../../resources/js/Guest/Pages/tracking_attendances/main.vue", import.meta.url), "utf8");
const {descriptor} = parse(source);
const script = descriptor.script.content.replace(/^import .*;\r?$/gm, "").replace("export default", "return");
const component = new Function("InitialPageMixin", "CodeScanner", script)({}, {});

const expiryLabel = expiresAt => component.computed.expiresAtLabel.call({access: {expires_at: expiresAt}});
const unixSeconds = iso => Date.parse(iso) / 1000;

test("la asistencia muestra el vencimiento en hora de Lima incluso si cambia el día", () => {
    assert.match(expiryLabel(unixSeconds("2026-12-08T18:46:00Z")), /^08\/12\/2026,?\s+13:46$/);
    assert.match(expiryLabel(unixSeconds("2026-12-08T04:30:00Z")), /^07\/12\/2026,?\s+23:30$/);
    assert.match(expiryLabel(unixSeconds("2026-12-08T05:15:00Z")), /^08\/12\/2026,?\s+00:15$/);
    assert.match(descriptor.template.content, /Enlace vigente hasta \(hora de Lima\)/);
});

test("la asistencia omite el vencimiento si el valor no representa una fecha", () => {
    for(const value of [undefined, null, 0, -1, NaN, Infinity, 123.45, "sin fecha", Number.MAX_SAFE_INTEGER]) {
        assert.equal(expiryLabel(value), "");
    }
    assert.match(descriptor.template.content, /class="fg-guest-attendance__expires" v-if="expiresAtLabel"/);
});

test("la página carga sus datos sin iniciar el escáner antes de que se detecte la cámara", async () => {
    let loaded = false;
    await component.mounted.call({
        loadInitialParams: callback => callback(),
        initParams: () => { loaded = true; },
        $nextTick: callback => callback(),
        $refs: {scannerQr: {startScanner: () => assert.fail("El lector debe esperar la acción Escanear QR")}}
    });

    assert.equal(loaded, true);
});
