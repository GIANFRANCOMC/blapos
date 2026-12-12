<template>
    <FormModal :modal-id="modalId" title="Enlace de asistencia" :show-submit="false" @hide="closing" @hidden="closed">
        <div v-if="branch" class="fg-stack">
            <div>
                <h3 class="fg-section-title">{{ branch.name }}</h3>
                <p v-if="!link" class="fg-help mb-0">Genera un enlace temporal para abrir el escáner de esta sucursal.</p>
            </div>
            <template v-if="link">
                <FgField label="Enlace firmado" v-slot="{id}">
                    <input :id="id" ref="linkInput" :value="link.url" type="url" class="form-control" readonly>
                </FgField>
                <p class="fg-help mb-0">Vence en hora de Lima <time :datetime="link.expiresAt">{{ link.expiryLabel }}</time></p>
            </template>
            <FgField v-else label="Vigencia del enlace" required>
                <FgSelect v-model="validityMinutes" :options="validity.options" :reduce="option => option.minutes"
                    :clearable="false" :searchable="false" :disabled="loading"/>
            </FgField>
            <p v-if="error" class="fg-error mb-0" role="alert">{{ error }}</p>
            <p class="fg-help mb-0" role="status" :class="{'visually-hidden': !copied}">{{ copied ? 'Enlace copiado' : '' }}</p>
        </div>
        <template #footer>
            <div v-if="link" class="d-flex flex-wrap gap-2">
                <FgButton ref="copyButton" tone="secondary" :loading="copying" icon="fa-solid fa-clipboard" @click="copy">Copiar enlace</FgButton>
                <a class="fg-button" :href="link.url" target="_blank" rel="noopener noreferrer">
                    <AttendanceScannerIcon/>
                    <span>Abrir escáner</span>
                </a>
            </div>
            <FgButton v-else :loading="loading" :disabled="!branch || !hasValidDuration" @click="generate">
                <AttendanceScannerIcon v-if="!loading"/>
                <span>{{ error ? 'Volver a intentar' : 'Generar enlace' }}</span>
            </FgButton>
        </template>
    </FormModal>
</template>

<script setup>
import {computed, nextTick, onBeforeUnmount, ref, shallowRef} from "vue";
import AttendanceScannerIcon from "@/Shared/AttendanceScannerIcon.vue";
import {formatAttendanceExpiry} from "@/Shared/AttendanceExpiry.js";
import FormModal from "@System/Components/Generics/FormModal.vue";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgField from "@System/Components/Figma/FgField.vue";
import FgSelect from "@System/Components/Figma/FgSelect.vue";
import {modals} from "@System/Helpers/Alerts.js";
import {writeClipboard} from "@System/Helpers/Clipboard.js";
import {createLatestRequest} from "@System/Helpers/LatestRequest.js";
import * as Requests from "@System/Helpers/Requests.js";

const props = defineProps({routeTemplate: {type: String, default: ""}, validity: {type: Object, required: true}});
const modalId = "branchAttendanceLinkModal";
const request = createLatestRequest();
const branch = shallowRef(null);
const link = shallowRef(null);
const linkInput = ref(null);
const copyButton = ref(null);
const error = ref("");
const loading = ref(false);
const copying = ref(false);
const copied = ref(false);
const validityMinutes = ref(null);
const hasValidDuration = computed(() => props.validity.options.some(option => option.minutes === validityMinutes.value));
let opener;
let isClosing = false;

function open(record, trigger = document.activeElement) {
    if(branch.value || record?.status !== "active" || !/^[1-9]\d{0,19}$/.test(String(record.id))
        || !props.routeTemplate.includes("__branch__")) return;

    opener = trigger?.closest(".fg-menu")?.querySelector('[data-bs-toggle="dropdown"]') || trigger;
    branch.value = {id: record.id, name: record.name};
    validityMinutes.value = props.validity.defaultMinutes;
    modals({type: "show", id: modalId});
}

async function generate() {
    if(!branch.value || !hasValidDuration.value || loading.value || link.value || isClosing) return;

    const route = props.routeTemplate.replace("__branch__", String(branch.value.id));
    const ticket = request.start();
    loading.value = true;
    error.value = "";

    try {
        const result = await Requests.get({route, data: {expires_in_minutes: validityMinutes.value}, signal: ticket.signal});
        if(!ticket.current()) return;

        const data = result?.data?.data;
        const expiresAt = data?.expires_at;
        const expiryLabel = typeof expiresAt === "string" ? formatAttendanceExpiry(new Date(expiresAt)) : "";
        if(!Requests.valid({result}) || typeof data?.url !== "string" || !data.url || !expiryLabel) {
            error.value = "No se pudo generar el enlace. Vuelve a intentarlo.";
            return;
        }

        const generated = {url: data.url, expiresAt, expiryLabel};
        link.value = generated;
        await nextTick();
        if(ticket.current() && link.value === generated) copyButton.value?.$el?.focus({preventScroll: true});
    } catch {
        if(ticket.current()) error.value = "No se pudo generar el enlace. Vuelve a intentarlo.";
    } finally {
        if(ticket.current()) {
            loading.value = false;
            request.finish(ticket);
        }
    }
}

async function copy() {
    if(!link.value || copying.value || isClosing) return;

    const currentLink = link.value;
    copying.value = true;
    copied.value = false;
    error.value = "";

    try {
        await writeClipboard(currentLink.url);
        if(!isClosing && link.value === currentLink) copied.value = true;
    } catch {
        if(!isClosing && link.value === currentLink) {
            error.value = "No se pudo copiar. Selecciona y copia el enlace desde el campo.";
            linkInput.value?.focus({preventScroll: true});
            linkInput.value?.select();
        }
    } finally {
        if(!isClosing && link.value === currentLink) copying.value = false;
    }
}

function closing() {
    isClosing = true;
    request.cancel();
}

function closed() {
    const trigger = opener;
    opener = null;
    branch.value = null;
    link.value = null;
    validityMinutes.value = null;
    error.value = "";
    loading.value = false;
    copying.value = false;
    copied.value = false;
    isClosing = false;
    nextTick(() => {
        if(trigger?.isConnected && !trigger.disabled && trigger.getClientRects().length) trigger.focus({preventScroll: true});
    });
}

onBeforeUnmount(closing);
defineExpose({open});
</script>
