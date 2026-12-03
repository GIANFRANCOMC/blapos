<template>
    <FormModal :modal-id="modalId" title="Historial del cliente" modal-class="fg-customer-history-modal" :show-submit="false" @hidden="closed">
        <template #body><CustomerHistoryPanel v-if="visible && selected" :customer-id="selected.id" :customer="selected" :base-route="baseRoute" :initial-period="initialPeriod"/></template>
    </FormModal>
</template>
<script>
import FormModal from "@System/Components/Generics/FormModal.vue";
import * as Alerts from "@System/Helpers/Alerts.js";
import CustomerHistoryPanel from "./CustomerHistoryPanel.vue";
import {customerHistoryIdentity} from "./customerHistory.js";

export default {
    name: "CustomerHistoryModal",
    components: {FormModal, CustomerHistoryPanel},
    emits: ["fallback-focus"],
    props: {modalId: {type: String, default: "customerHistoryModal"}, baseRoute: {type: String, default: "/customers"}, initialPeriod: {type: String, default: "last_3_months"}},
    data() {return {visible: false, selected: null, opener: null};},
    methods: {
        open(record, opener = null) {
            if(!record?.id) return;
            const active = document.activeElement;
            this.opener = opener || active?.closest(".dropdown")?.querySelector('[data-bs-toggle="dropdown"]') || active;
            this.selected = customerHistoryIdentity(record);
            this.visible = true;
            Alerts.modals({type: "show", id: this.modalId});
        },
        closed() {
            this.visible = false;
            this.selected = null;
            const opener = this.opener;
            this.opener = null;
            this.$nextTick(() => {
                if(document.querySelector('.modal.show, .swal2-container')) return;
                if(opener?.isConnected && !opener.disabled) opener.focus({preventScroll: true});
                else this.$emit("fallback-focus");
            });
        }
    }
};
</script>
