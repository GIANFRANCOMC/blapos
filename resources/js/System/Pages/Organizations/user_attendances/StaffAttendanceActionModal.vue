<template>
    <FormModal :modal-id="modalId" :title="settings?.title || 'Asistencia del personal'"
        dialog-class="fg-attendance-modal" :show-submit="false" :close-disabled="saving || presentingErrors"
        @hidden="close">
        <form v-if="settings" ref="formElement" class="fg-attendance-modal__body" novalidate
            :aria-busy="saving || undefined" @submit.prevent="submit">
            <div class="fg-attendance-modal__notice">
                <strong>{{ record?.user?.name || 'Colaborador' }}</strong>
                <span v-if="record?.branch?.name" class="fg-help d-block">{{ record.branch.name }}</span>
            </div>
            <p class="fg-help mb-0">{{ settings.description }}</p>
            <div v-if="action === 'request'" class="fg-attendance-modal__fields">
                <FgField v-for="{key, label} in scheduleFields" :key="key" :label="label"
                    :error="fieldErrors[key]" :data-validation-field="key" v-slot="{id, invalid, describedBy}">
                    <div class="fg-field__control" :class="{'fg-field__control--invalid': invalid}">
                        <LocalizedDateField :id="id" v-model="draft[key]" type="datetime-local" class="fg-input"
                            :disabled="saving" :aria-invalid="invalid || undefined" :aria-describedby="describedBy"/>
                    </div>
                </FgField>
            </div>
            <div v-if="isReview && correction" class="fg-attendance-modal__notice">
                <strong>Solicitud de corrección</strong>
                <span v-if="correction.requested_check_in_at" class="fg-help d-block">
                    Ingreso propuesto · {{ formatStaffAttendanceDateTime(correction.requested_check_in_at) }}
                </span>
                <span v-if="correction.requested_check_out_at" class="fg-help d-block">
                    Salida propuesta · {{ formatStaffAttendanceDateTime(correction.requested_check_out_at) }}
                </span>
                <p v-if="correction.reason" class="fg-help text-break mb-0">{{ correction.reason }}</p>
            </div>
            <InputTextArea :key="action" :model-value="draft[settings.field]" :title="settings.label"
                v-bind="fieldAttrs" :data-validation-field="settings.field" :rows="3"
                :is-required="settings.required" :disabled="saving || fieldAttrs.disabled" has-text-bottom
                :text-bottom-info="fieldErrors[settings.field] || []"
                @update:model-value="draft[settings.field] = $event"/>
        </form>
        <template #footer>
            <FgButton :tone="action === 'reject' ? 'danger' : 'primary'" :loading="saving"
                :disabled="!settings || fieldAttrs.disabled || presentingErrors" @click="submit">
                {{ settings?.title }}
            </FgButton>
        </template>
    </FormModal>
</template>

<script setup>
import LocalizedDateField from "@/Shared/LocalizedDateField.vue";
import {computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch} from "vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FormModal from "@System/Components/Generics/FormModal.vue";
import InputTextArea from "@System/Components/InputTextArea.vue";
import {presentFormErrors} from "@System/Helpers/EntityFormFeedback.js";
import {systemFieldAttrs, systemFormLimitErrors} from "@System/Helpers/SystemFormLimits.js";
import {focusValidationField} from "@/Shared/ValidationFeedback.js";
import {formatStaffAttendanceDateTime, staffAttendanceDateTimeInputValue} from "./staffAttendanceDate.js";

const actions = {
    break: {title: "Iniciar pausa", description: "La pausa se registrará en esta jornada.",
        form: "staffBreak", field: "reason", label: "Motivo de la pausa", required: false},
    request: {title: "Solicitar corrección", description: "Indica al menos un horario en hora de Lima y el motivo. La solicitud quedará pendiente de revisión.",
        form: "staffCorrection", field: "reason", label: "Motivo de la corrección", required: true},
    approve: {title: "Aprobar corrección", description: "Los horarios aprobados se aplicarán a la jornada.",
        form: "staffCorrectionReview", field: "note", label: "Nota de revisión", required: false},
    reject: {title: "Rechazar corrección", description: "La jornada conservará sus horarios. Indica por qué rechazas la solicitud.",
        form: "staffCorrectionReview", field: "note", label: "Motivo del rechazo", required: true},
};
const scheduleFields = [
    {key: "checked_in_at", label: "Ingreso corregido"},
    {key: "checked_out_at", label: "Salida corregida"},
];
const props = defineProps({
    modalId: {type: String, required: true},
    action: {type: String, default: ""},
    record: {type: Object, default: null},
    correction: {type: Object, default: null},
    saving: Boolean,
    errors: {type: Object, default: () => ({})},
});
const emit = defineEmits(["submit", "hidden"]);
const formElement = ref(null);
const localErrors = ref({});
const presentingErrors = ref(false);
const draft = reactive({checked_in_at: "", checked_out_at: "", reason: "", note: ""});
const settings = computed(() => actions[props.action]);
const isReview = computed(() => props.action === "approve" || props.action === "reject");
const fieldAttrs = computed(() => settings.value ? systemFieldAttrs(settings.value.form, settings.value.field) : {});
const fieldErrors = computed(() => ({...props.errors, ...localErrors.value}));
let modal;
let feedback;

function resetDraft() {
    feedback?.abort();
    localErrors.value = {};
    draft.checked_in_at = staffAttendanceDateTimeInputValue(props.record?.checked_in_at);
    draft.checked_out_at = staffAttendanceDateTimeInputValue(props.record?.checked_out_at);
    draft.reason = "";
    draft.note = "";
}

function focusInitialField() {
    const firstField = props.action === "request" ? scheduleFields[0].key : settings.value?.field;
    if(firstField) focusValidationField(formElement.value, firstField);
}

async function showErrors(errors) {
    if(!formElement.value || !Object.keys(errors || {}).length || presentingErrors.value) return;
    const controller = new AbortController();
    feedback = controller;
    presentingErrors.value = true;
    try {
        await nextTick();
        await presentFormErrors({errors, modalId: props.modalId, signal: controller.signal,
            labels: {_form: "Formulario"}, description: "Corrige los campos indicados para continuar."});
    } finally {
        if(feedback === controller) {
            presentingErrors.value = false;
            feedback = null;
        }
    }
}

function submit() {
    if(!settings.value || !props.record || props.saving || presentingErrors.value || fieldAttrs.value.disabled) return;
    if(isReview.value && !props.correction) return;

    const {field, form} = settings.value;
    const note = draft[field].trim();
    const errors = systemFormLimitErrors(form, {[field]: note});
    if(props.action === "reject" && !note) errors.note = ["Indica el motivo del rechazo."];

    let data = isReview.value ? {approve: props.action === "approve", note: note || null} : {reason: note};
    if(props.action === "request") {
        const checkedIn = draft.checked_in_at || null;
        const checkedOut = draft.checked_out_at || null;
        if(!checkedIn && !checkedOut) errors.checked_in_at = ["Indica el ingreso o la salida que deseas corregir."];
        if(checkedIn && checkedOut && checkedOut <= checkedIn) errors.checked_out_at = ["La salida debe ser posterior al ingreso."];
        data = {...data, checked_in_at: checkedIn, checked_out_at: checkedOut};
    }

    localErrors.value = errors;
    if(Object.keys(errors).length) return showErrors(errors);
    emit("submit", {action: props.action, record: props.record, correction: props.correction, data});
}

function close() {
    resetDraft();
    emit("hidden");
}

watch(() => [props.action, props.record, props.correction], resetDraft, {immediate: true});
watch(() => props.errors, showErrors, {flush: "post"});
onMounted(() => {
    modal = document.getElementById(props.modalId);
    modal?.addEventListener("shown.bs.modal", focusInitialField);
});
onBeforeUnmount(() => {
    feedback?.abort();
    modal?.removeEventListener("shown.bs.modal", focusInitialField);
});
</script>
