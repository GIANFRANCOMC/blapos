import { createApp, h, ref } from 'vue';
import LocalizedDateField from './LocalizedDateField.vue';

let fieldCount = 0;

export function mountLocalizedDateFields(popup) {
    const fields = new Map();

    popup.querySelectorAll('input[data-localized-date]').forEach((placeholder) => {
        const value = ref(placeholder.value);
        const field = ref(null);
        const attributes = Object.fromEntries(placeholder.getAttributeNames().map((name) => [name, placeholder.getAttribute(name)]));
        delete attributes.value;
        const { type, 'data-localized-date': calendarType, ...inputAttributes } = attributes;
        const host = document.createElement('span');
        placeholder.replaceWith(host);

        const app = createApp({
            render: () => h(LocalizedDateField, {
                ...inputAttributes,
                ref: field,
                type: calendarType || type,
                modelValue: value.value,
                'onUpdate:modelValue': (newValue) => { value.value = newValue; },
            }),
        });
        app.config.idPrefix = 'calendario-' + ++fieldCount;
        app.mount(host);
        fields.set(placeholder.id, { app, field, value });
    });

    return {
        get: (id) => fields.get(id)?.value.value ?? '',
        reportValidity: (id) => fields.get(id)?.field.value?.reportValidity() ?? true,
        destroy() {
            fields.forEach(({ app }) => app.unmount());
            fields.clear();
        },
    };
}
