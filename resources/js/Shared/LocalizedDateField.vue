<template>
    <div ref="root" class="localized-date">
        <input
            ref="input"
            v-bind="$attrs"
            :class="['localized-date__input', { 'fg-input': !$attrs.class }]"
            :value="draft"
            :placeholder="$attrs.placeholder || formatHint"
            :disabled="disabled"
            :readonly="readonly"
            :required="required"
            :autocomplete="$attrs.autocomplete ?? 'off'"
            :inputmode="$attrs.inputmode ?? 'text'"
            type="text"
            @input="onInput"
            @change="onChange"
            @keydown.alt.down.prevent="showCalendar"
        >
        <input v-if="name" type="hidden" :name="name" :value="value" :form="$attrs.form" :disabled="disabled">
        <button
            v-if="!readonly"
            ref="trigger"
            class="localized-date__trigger"
            type="button"
            :disabled="disabled"
            :aria-label="calendarLabel"
            :aria-controls="opened ? calendarId : undefined"
            :aria-expanded="opened"
            aria-haspopup="dialog"
            @click="opened ? closeCalendar() : showCalendar()"
        >
            <i aria-hidden="true" class="fa-regular fa-calendar"></i>
        </button>

        <Teleport v-if="opened" :to="overlayHost">
            <div
                :id="calendarId"
                ref="panel"
                class="localized-date__panel"
                :style="panelPosition"
                role="dialog"
                :aria-label="calendarLabel"
                popover="manual"
                tabindex="-1"
                @keydown.esc.stop.prevent="closeCalendar(true)"
            >
                <div class="localized-date__navigation">
                    <button
                        type="button"
                        class="localized-date__button"
                        :aria-label="type === 'month' ? 'Año anterior' : 'Mes anterior'"
                        :disabled="!canMove(-1)"
                        @click="navigate(-1)"
                    ><i aria-hidden="true" class="fa-solid fa-chevron-left"></i></button>
                    <select v-if="type !== 'month'" aria-label="Mes" :value="viewMonth" @change="jumpMonth($event.target.value)">
                        <option v-for="(month, index) in months" :key="month" :value="index + 1" :disabled="!withinMonth(viewYear, index + 1)">{{ month }}</option>
                    </select>
                    <input
                        aria-label="Año"
                        type="number"
                        inputmode="numeric"
                        :value="viewYear"
                        :min="minYear"
                        :max="maxYear"
                        @change="jumpYear"
                        @keydown.enter.prevent="jumpYear"
                    >
                    <button
                        type="button"
                        class="localized-date__button"
                        :aria-label="type === 'month' ? 'Año siguiente' : 'Mes siguiente'"
                        :disabled="!canMove(1)"
                        @click="navigate(1)"
                    ><i aria-hidden="true" class="fa-solid fa-chevron-right"></i></button>
                </div>

                <div v-if="type === 'month'" class="localized-date__months" :aria-label="String(viewYear)" role="group">
                    <button
                        v-for="(month, index) in months"
                        :key="month"
                        :data-day="isoDate(viewYear, index + 1)"
                        type="button"
                        class="localized-date__button"
                        :disabled="!selectable(isoDate(viewYear, index + 1))"
                        :aria-pressed="workingDate === isoDate(viewYear, index + 1)"
                        @click="selectDate(isoDate(viewYear, index + 1))"
                    >{{ month }}</button>
                </div>
                <template v-else>
                    <div class="localized-date__days" aria-hidden="true">
                        <span v-for="weekday in weekdays" :key="weekday">{{ weekday }}</span>
                    </div>
                    <div class="localized-date__days" :aria-label="monthHeading" role="group" @keydown="navigateDays">
                        <span v-for="offset in leadingDays" :key="'offset-' + offset" aria-hidden="true"></span>
                        <button
                            v-for="day in days"
                            :key="day.value"
                            type="button"
                            class="localized-date__button"
                            :data-day="day.value"
                            :aria-label="day.label"
                            :tabindex="focusedDay === day.value ? 0 : -1"
                            :aria-pressed="workingDate === day.value"
                            :aria-current="day.value === today ? 'date' : undefined"
                            :disabled="!day.enabled"
                            @focus="focusedDay = day.value"
                            @click="selectDate(day.value)"
                        >{{ day.number }}</button>
                    </div>
                </template>

                <div v-if="type === 'datetime-local'" class="localized-date__time">
                    <label :for="calendarId + '-time'">Hora</label>
                    <input
                        :id="calendarId + '-time'"
                        v-model="workingTime"
                        type="text"
                        placeholder="hh:mm"
                        :aria-describedby="calendarId + '-hint'"
                        autocomplete="off"
                        @keydown.enter.prevent="applyDatetime"
                    >
                    <span :id="calendarId + '-hint'" class="localized-date__time-hint">Formato de 24 horas</span>
                    <button
                        class="localized-date__button localized-date__apply"
                        type="button"
                        :disabled="!chosenDatetime || !!timeError"
                        @click="applyDatetime"
                    >Aplicar</button>
                    <span v-if="timeError" class="localized-date__time-error" aria-live="polite">{{ timeError }}</span>
                </div>
            </div>
        </Teleport>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, useId, watch } from 'vue';
import { civilDate, dateValidity, daysInMonth, displayDate, isoDate, parseDateDraft, parseTime } from './LocalizedDate.js';
import { getAppLocale } from './Locale.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    modelValue: { type: String, default: '' },
    type: { type: String, default: 'date' },
    name: { type: String, default: '' },
    min: { type: String, default: '' },
    max: { type: String, default: '' },
    step: { type: [String, Number], default: '' },
    required: Boolean,
    disabled: Boolean,
    readonly: Boolean,
});
const emit = defineEmits(['update:modelValue', 'input', 'change']);

const root = ref(null);
const input = ref(null);
const trigger = ref(null);
const panel = ref(null);
const opened = ref(false);
const overlayHost = shallowRef(null);
const panelPosition = ref({});
const returnFocus = shallowRef(null);
let owningForm;
const calendarId = useId() + '-calendario';
const now = new Date();
const today = isoDate(now.getFullYear(), now.getMonth() + 1, now.getDate());
const locale = getAppLocale();
const monthFormatter = new Intl.DateTimeFormat(locale, { month: 'long', timeZone: 'UTC' });
const dayFormatter = new Intl.DateTimeFormat(locale, { dateStyle: 'full', timeZone: 'UTC' });
const months = Array.from({ length: 12 }, (_, index) => monthFormatter.format(civilDate(2000, index + 1, 1)));
const weekdays = ['Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá', 'Do'];
const draft = ref(displayDate(props.modelValue, props.type));
const value = computed(() => parseDateDraft(draft.value, props.type) ?? '');
const minValue = computed(() => parseDateDraft(props.min, props.type) || '');
const maxValue = computed(() => parseDateDraft(props.max, props.type) || '');
const minYear = computed(() => +minValue.value.slice(0, 4) || 1);
const maxYear = computed(() => +maxValue.value.slice(0, 4) || 9999);
const formatHint = computed(() => ({ month: 'mm/aaaa', date: 'dd/mm/aaaa', 'datetime-local': 'dd/mm/aaaa hh:mm' }[props.type]));
const calendarLabel = computed(() => props.type === 'month' ? 'Selector de mes' : 'Calendario');
const viewYear = ref(now.getFullYear());
const viewMonth = ref(now.getMonth() + 1);
const workingDate = ref('');
const focusedDay = ref('');
const workingTime = ref('');
const monthHeading = computed(() => months[viewMonth.value - 1] + ' de ' + viewYear.value);
const leadingDays = computed(() => (civilDate(viewYear.value, viewMonth.value, 1).getUTCDay() + 6) % 7);
const days = computed(() => Array.from({ length: daysInMonth(viewYear.value, viewMonth.value) }, (_, index) => {
    const number = index + 1;
    const date = isoDate(viewYear.value, viewMonth.value, number);

    return {
        number,
        value: date,
        label: dayFormatter.format(civilDate(viewYear.value, viewMonth.value, number)),
        enabled: selectable(date),
    };
}));
const chosenDatetime = computed(() => {
    const time = parseTime(workingTime.value.trim());
    return workingDate.value && time ? workingDate.value + 'T' + time : '';
});
const timeError = computed(() => {
    if (!workingDate.value || !workingTime.value.trim()) return '';
    if (!chosenDatetime.value) return 'Ingresa una hora válida.';

    return dateValidity(chosenDatetime.value, props);
});

watch(() => props.modelValue, (modelValue) => {
    if (value.value !== (parseDateDraft(modelValue, props.type) ?? '')) {
        draft.value = displayDate(modelValue, props.type);
    }
});
watch(() => props.type, () => {
    closeCalendar();
    draft.value = displayDate(props.modelValue, props.type);
});

function syncValidity() {
    input.value?.setCustomValidity(props.disabled || props.readonly ? '' : dateValidity(draft.value, props));
}

watch([draft, () => props.type, () => props.min, () => props.max, () => props.step, () => props.required, () => props.disabled, () => props.readonly], syncValidity);
watch([() => props.disabled, () => props.readonly], ([disabled, readonly]) => {
    if (disabled || readonly) closeCalendar();
});

function onInput(event) {
    draft.value = event.target.value;
    syncValidity();
    emit('update:modelValue', value.value);
    emit('input', event);
}

function onChange(event) {
    if (value.value) draft.value = displayDate(value.value, props.type);
    emit('change', event);
}

function guardInvalidSubmission(event) {
    if (!draft.value.trim() || !input.value?.willValidate) return;

    syncValidity();
    if (input.value.validity.valid) return;

    event.preventDefault();
    event.stopImmediatePropagation();
    input.value.reportValidity();
}

function withinMonth(year, month) {
    const period = isoDate(year, month);

    return (!minValue.value || period >= minValue.value.slice(0, 7))
        && (!maxValue.value || period <= maxValue.value.slice(0, 7));
}

function selectable(date) {
    if (props.type !== 'datetime-local') return !dateValidity(date, props);

    return (!minValue.value || date >= minValue.value.slice(0, 10))
        && (!maxValue.value || date <= maxValue.value.slice(0, 10));
}

function setView(date) {
    const [year, month] = date.split('-').map(Number);
    viewYear.value = year;
    viewMonth.value = month;
    focusedDay.value = selectable(date) ? date : days.value.find((day) => day.enabled)?.value ?? '';
}

function jumpYear(event) {
    const year = Math.min(maxYear.value, Math.max(minYear.value, Number(event.target.value) || viewYear.value));
    event.target.value = year;
    const month = withinMonth(year, viewMonth.value) ? viewMonth.value : months.findIndex((_, index) => withinMonth(year, index + 1)) + 1;
    if (month) viewDate(year, month);
}

function jumpMonth(month) {
    viewDate(viewYear.value, Number(month));
}

function viewDate(year, month) {
    const day = Math.min(Number(focusedDay.value.slice(8)) || 1, daysInMonth(year, month));
    setView(props.type === 'month' ? isoDate(year, month) : isoDate(year, month, day));
}

function navigationDate(direction) {
    return props.type === 'month'
        ? civilDate(viewYear.value + direction, viewMonth.value, 1)
        : civilDate(viewYear.value, viewMonth.value + direction, 1);
}

function canMove(direction) {
    const date = navigationDate(direction);
    const year = date.getUTCFullYear();

    return props.type === 'month'
        ? year >= minYear.value && year <= maxYear.value
        : year >= 1 && year <= 9999 && withinMonth(year, date.getUTCMonth() + 1);
}

function navigate(direction) {
    if (!canMove(direction)) return;

    const date = navigationDate(direction);
    const year = date.getUTCFullYear();
    if (props.type === 'month') {
        viewYear.value = year;
    } else {
        viewDate(year, date.getUTCMonth() + 1);
    }
}

function focusDay(value) {
    const target = value && panel.value?.querySelector('[data-day="' + value + '"]:not(:disabled)');
    (target || panel.value)?.focus();
}

function navigateDays(event) {
    if (!focusedDay.value) return;
    const [year, month, day] = focusedDay.value.split('-').map(Number);
    const dayOfWeek = (civilDate(year, month, day).getUTCDay() + 6) % 7;
    const offsets = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7, Home: -dayOfWeek, End: 6 - dayOfWeek };
    let next;
    if (Object.hasOwn(offsets, event.key)) {
        next = civilDate(year, month, day + offsets[event.key]);
    } else if (event.key === 'PageUp' || event.key === 'PageDown') {
        event.preventDefault();
        navigate(event.key === 'PageUp' ? -1 : 1);
        nextTick(() => focusDay(focusedDay.value));
        return;
    } else {
        return;
    }

    event.preventDefault();
    const nextYear = next.getUTCFullYear();
    if (nextYear < 1 || nextYear > 9999) return;
    const date = isoDate(nextYear, next.getUTCMonth() + 1, next.getUTCDate());
    if (selectable(date)) {
        setView(date);
        nextTick(() => focusDay(date));
    }
}

function positionPanel() {
    if (!opened.value || !panel.value || !root.value) return;

    const anchor = root.value.getBoundingClientRect();
    const viewport = window.visualViewport;
    const left = viewport?.offsetLeft ?? 0;
    const top = viewport?.offsetTop ?? 0;
    const width = viewport?.width ?? document.documentElement.clientWidth;
    const height = viewport?.height ?? document.documentElement.clientHeight;
    const panelWidth = Math.min(304, width - 16);
    const above = anchor.top - top - 12;
    const below = top + height - anchor.bottom - 12;
    const displayAbove = below < panel.value.scrollHeight && above > below;
    panelPosition.value = {
        width: panelWidth + 'px',
        left: Math.max(left + 8, Math.min(anchor.right - panelWidth, left + width - panelWidth - 8)) + 'px',
        top: (displayAbove ? Math.max(top + 8, anchor.top - 4 - Math.min(above, panel.value.scrollHeight)) : anchor.bottom + 4) + 'px',
        maxHeight: Math.max(0, displayAbove ? above : below) + 'px',
        visibility: 'visible',
    };
}

async function showCalendar(event) {
    if (opened.value || props.disabled || props.readonly || !root.value) return;

    const selected = value.value;
    const defaultDate = selected || today.slice(0, props.type === 'month' ? 7 : 10);
    const minDate = minValue.value.split('T')[0];
    const maxDate = maxValue.value.split('T')[0];
    const initial = defaultDate.split('T')[0];
    const inRange = minDate && initial < minDate ? minDate : maxDate && initial > maxDate ? maxDate : initial;
    returnFocus.value = event?.currentTarget ?? trigger.value;
    workingDate.value = selected.split('T')[0];
    workingTime.value = selected.split('T')[1] || minValue.value.split('T')[1] || '00:00';
    setView(inRange);
    overlayHost.value = root.value.closest('.swal2-popup, .modal, dialog[open], [aria-modal="true"]') ?? document.body;
    panelPosition.value = { visibility: 'hidden' };
    opened.value = true;
    await nextTick();
    panel.value?.showPopover?.();
    positionPanel();
    await nextTick();
    focusDay(props.type === 'month' ? inRange : focusedDay.value);
}

function closeCalendar(restoreFocus = false) {
    if (!opened.value) return;
    opened.value = false;
    if (restoreFocus) (returnFocus.value || trigger.value)?.focus();
}

function selectDate(date) {
    if (props.type === 'datetime-local') {
        workingDate.value = date;
        if (date === minValue.value.slice(0, 10) && workingTime.value < minValue.value.slice(11)) {
            workingTime.value = minValue.value.slice(11);
        }
        if (date === maxValue.value.slice(0, 10) && workingTime.value > maxValue.value.slice(11)) {
            workingTime.value = maxValue.value.slice(11);
        }
    } else {
        commit(date);
    }
}

function applyDatetime() {
    if (chosenDatetime.value && !timeError.value) commit(chosenDatetime.value);
}

function commit(date) {
    draft.value = displayDate(date, props.type);
    input.value.value = draft.value;
    input.value.dispatchEvent(new Event('input', { bubbles: true }));
    input.value.dispatchEvent(new Event('change', { bubbles: true }));
    closeCalendar(true);
}

function handleOutside(event) {
    if (!root.value?.contains(event.target) && !panel.value?.contains(event.target)) closeCalendar();
}

function toggleListeners(add) {
    const method = add ? 'addEventListener' : 'removeEventListener';
    document[method]('pointerdown', handleOutside);
    document[method]('focusin', handleOutside);
    window[method]('resize', positionPanel);
    window[method]('scroll', positionPanel, true);
    window.visualViewport?.[method]('resize', positionPanel);
    window.visualViewport?.[method]('scroll', positionPanel);
}

watch(opened, (opening) => toggleListeners(opening));
watch([viewYear, viewMonth, timeError], () => nextTick(positionPanel));
onMounted(() => {
    syncValidity();
    owningForm = input.value?.form;
    owningForm?.addEventListener('submit', guardInvalidSubmission, true);
});
onBeforeUnmount(() => {
    toggleListeners(false);
    owningForm?.removeEventListener('submit', guardInvalidSubmission, true);
});

defineExpose({
    focus: (options) => input.value?.focus(options),
    select: () => input.value?.select(),
    checkValidity: () => input.value?.checkValidity(),
    reportValidity: () => input.value?.reportValidity(),
    get value() { return value.value; },
});
</script>

<style scoped>
.localized-date {
    display: inline-flex;
    position: relative;
    width: 100%;
    min-width: 0;
}

.localized-date__input {
    width: 100%;
}

.localized-date__input:not([readonly]) {
    padding-inline-end: 2.5rem;
}

.localized-date__trigger {
    position: absolute;
    inset-inline-end: 0.25rem;
    inset-block: 0.125rem;
    display: grid;
    place-items: center;
    width: 2.125rem;
    border: 0;
    border-radius: 0.375rem;
    background: transparent;
    color: var(--fg-muted);
    cursor: pointer;
}

.localized-date__trigger:hover:not(:disabled),
.localized-date__button:hover:not(:disabled) {
    color: var(--fg-primary);
    background: var(--fg-primary-soft);
}

.localized-date__trigger:disabled,
.localized-date__button:disabled {
    opacity: 0.4;
    cursor: default;
}

.localized-date__panel {
    position: fixed;
    inset: auto;
    z-index: var(--fg-layer-select);
    overflow: auto;
    overscroll-behavior: contain;
    margin: 0;
    padding: 0.625rem;
    border: 1px solid var(--fg-border);
    border-radius: var(--fg-radius);
    background: var(--fg-surface);
    color: var(--fg-text);
    box-shadow: var(--fg-shadow);
    font-size: var(--fg-section-size);
}

.localized-date__navigation {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    margin-block-end: 0.375rem;
}

.localized-date__navigation select,
.localized-date__navigation input,
.localized-date__time input {
    min-width: 0;
    min-height: 2.375rem;
    padding-inline: 0.375rem;
    border: 1px solid var(--fg-border);
    border-radius: 0.375rem;
    background: var(--fg-surface);
    color: inherit;
    font: inherit;
}

.localized-date__navigation select {
    flex: 1;
}

.localized-date__navigation input {
    width: 5rem;
}

.localized-date__navigation input:first-of-type:nth-child(2) {
    flex: 1;
}

.localized-date__button {
    display: grid;
    place-items: center;
    min-width: 2.125rem;
    min-height: 2.25rem;
    padding: 0.125rem;
    border: 1px solid transparent;
    border-radius: 0.375rem;
    background: transparent;
    color: inherit;
    font: inherit;
    cursor: pointer;
}

.localized-date__button[aria-current='date'] {
    border-color: var(--fg-primary);
}

.localized-date__button[aria-pressed='true'],
.localized-date__apply {
    background: var(--fg-primary);
    color: var(--fg-surface);
}

.localized-date__button:focus-visible,
.localized-date__trigger:focus-visible {
    outline: 2px solid var(--fg-primary);
    outline-offset: -2px;
}

.localized-date__days,
.localized-date__months {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 0.125rem;
    text-align: center;
}

.localized-date__days span {
    color: var(--fg-muted);
    font-size: var(--fg-help-size);
}

.localized-date__days .localized-date__button {
    min-width: 0;
}

.localized-date__months {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.localized-date__time {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: 0.375rem;
    margin-block-start: 0.5rem;
    padding-block-start: 0.5rem;
    border-block-start: 1px solid var(--fg-border);
}

.localized-date__time-hint,
.localized-date__time-error {
    grid-column: 1 / -1;
    grid-row: 2;
    color: var(--fg-muted);
    font-size: var(--fg-help-size);
}

.localized-date__time-error {
    grid-row: 3;
    color: var(--fg-danger);
}

.localized-date__apply {
    padding-inline: 0.625rem;
}

@media (pointer: coarse) {
    .localized-date .localized-date__input,
    .localized-date__navigation select,
    .localized-date__navigation input,
    .localized-date__time input {
        font-size: var(--fg-modal-title-size);
    }
}
</style>
