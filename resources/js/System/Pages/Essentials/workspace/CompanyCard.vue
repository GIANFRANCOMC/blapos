<template>
    <section class="fg-workspace__panel fg-workspace__context" aria-labelledby="workspace-company-title">
        <h2 id="workspace-company-title">Tu empresa</h2>

        <div class="fg-workspace__company-summary">
            <span class="fg-workspace__company-logo" aria-hidden="true">
                <img v-if="company.logomark_url" :src="company.logomark_url" alt="">
                <i v-else class="fa-regular fa-building"></i>
            </span>
            <div class="fg-workspace__company-identity">
                <strong>{{ company.name || company.commercial_name || "Empresa" }}</strong>
                <p v-if="company.document_number" class="fg-workspace__company-document">
                    <span class="fg-workspace__company-document-type">{{ company.document_type || "Documento" }}</span>
                    <span class="fg-workspace__company-document-number">{{ company.document_number }}</span>
                </p>
            </div>
        </div>

        <details v-if="details.length || hasSupport" class="fg-workspace__company-disclosure">
            <summary>
                <span>{{ disclosureLabel }}</span>
                <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
            </summary>
            <dl v-if="details.length" class="fg-workspace__company-details">
                <div
                    v-for="detail in details"
                    :key="detail.label"
                    :class="['fg-workspace__company-detail', detail.full ? 'fg-workspace__company-detail--full' : 'fg-workspace__company-detail--compact']">
                    <dt class="colon-at-end">
                        <span class="fg-workspace__company-detail-icon" aria-hidden="true"><i :class="detail.icon"></i></span>
                        {{ detail.label }}
                    </dt>
                    <dd class="fg-workspace__company-value">
                        <span class="fg-workspace__company-text">{{ detail.value }}</span>
                    </dd>
                </div>
            </dl>
            <section v-if="hasSupport" class="fg-workspace__support" aria-labelledby="workspace-support-title">
                <h3 id="workspace-support-title">Ayuda de Blapos</h3>
                <div class="fg-workspace__support-links">
                    <a v-if="support.email" class="fg-link" :href="`mailto:${support.email}`">
                        <i class="fa-regular fa-envelope" aria-hidden="true"></i>
                        <span>Escríbenos</span>
                    </a>
                    <a v-if="support.phone_href" class="fg-link" :href="`tel:${support.phone_href}`">
                        <i class="fa-solid fa-phone" aria-hidden="true"></i>
                        <span>Llámanos</span>
                    </a>
                </div>
            </section>
        </details>
    </section>
</template>

<script>
export default {
    name: "CompanyCard",
    props: {
        company: {type: Object, required: true},
        support: {type: Object, default: () => ({})}
    },
    computed: {
        hasSupport() {
            return Boolean(this.support.email || this.support.phone_href);
        },
        disclosureLabel() {
            if(!this.hasSupport) return "Ver datos de la empresa";

            return this.details.length ? "Datos y contacto" : "Contacto";
        },
        details() {
            const company = this.company;
            const commercialName = company.commercial_name === company.name ? "" : company.commercial_name;

            return [
                {label: "Nombre comercial", value: commercialName, icon: "fa-solid fa-building", full: true},
                {label: "Dirección", value: company.address, icon: "fa-solid fa-location-dot", full: true},
                {label: "Correo electrónico", value: company.email, icon: "fa-regular fa-envelope", full: true},
                {label: "Teléfono", value: company.telephone, icon: "fa-solid fa-phone"},
                {label: "WhatsApp", value: company.socials?.whatsapp, icon: "fa-brands fa-whatsapp"},
                {label: "Facebook", value: company.socials?.facebook, icon: "fa-brands fa-facebook-f"},
                {label: "Instagram", value: company.socials?.instagram, icon: "fa-brands fa-instagram"}
            ].filter(detail => String(detail.value ?? "").trim());
        }
    }
};
</script>
