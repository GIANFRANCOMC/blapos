import assert from "node:assert/strict";
import {readFileSync} from "node:fs";
import test from "node:test";
import {parse} from "@vue/compiler-sfc";

test("maestros automáticos es de solo lectura y clientes condiciona Registrar huella", () => {

    const masters = readFileSync(new URL("../../resources/js/System/Pages/General/master_data/main.vue", import.meta.url), "utf8");
    const customers = readFileSync(new URL("../../resources/js/System/Pages/Customers/customers/main.vue", import.meta.url), "utf8");
    const directory = readFileSync(new URL("../../resources/js/System/Pages/Customers/customers/CustomerDirectoryTable.vue", import.meta.url), "utf8");
    const styles = readFileSync(new URL("../../resources/css/Shared/components.css", import.meta.url), "utf8");

    assert.equal(parse(masters, {filename: "master_data/main.vue"}).errors.length, 0);
    assert.equal(parse(customers, {filename: "customers/main.vue"}).errors.length, 0);
    assert.equal(parse(directory, {filename: "customers/CustomerDirectoryTable.vue"}).errors.length, 0);
    assert.match(masters, /code: "automatic"/);
    assert.match(masters, /v-if="selectedResourceCode === 'automatic'"/);
    assert.match(masters, /v-else class="fg-master-data__grid"/);
    assert.match(masters, /<AppTabs[\s\S]*?:tabs="resourceTabs"[\s\S]*?variant="descriptive"/);
    assert.match(masters, /@update:modelValue="selectResource"/);
    assert.match(masters, /role="tabpanel"/);
    assert.doesNotMatch(masters, /<aside class="br-master-data__resources">/);
    assert.match(styles, /\.fg-tabs__list \{[^}]*display: flex;[^}]*flex-direction: column;/);
    assert.match(customers, /:can-register-fingerprint="canRegisterCustomerFingerprint"/);
    assert.match(directory, /<li v-if="canRegisterFingerprint">/);
    assert.match(customers, /this\.customerActions\.registerBiometricFingerprint && this\.automaticSettings\.customer_fingerprint_registration === true/);
    assert.match(customers, /this\.automaticSettings\.customer_fingerprint_registration === true/);

});
