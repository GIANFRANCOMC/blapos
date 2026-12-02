<template>
    <div class="fg-customer-carnet">
        <div ref="carnet" class="carnet-card-entity" :style="{backgroundImage: backgroundUrl}">
            <div class="carnet-header-entity"><span>{{ header }}</span><img v-if="fallbackUrl" :src="fallbackUrl" class="carnet-watermark-entity" alt="" @error="onImageError"/></div>
            <div class="carnet-content-entity">
                <FgListLoading v-if="isLoading" label="Generando el código del carnet…"/>
                <template v-else-if="qrImage">
                    <div class="carnet-qr-entity"><img :src="qrImage" :alt="`Código QR del carnet de ${title}`" width="320" height="320"/></div>
                    <div class="carnet-identity-entity"><strong>{{ title }}</strong><span>{{ subtitle }}</span></div>
                </template>
                <p v-else class="fg-help" role="alert">No se pudo generar el código. Cierra el carnet y vuelve a intentarlo.</p>
            </div>
        </div>
        <div class="fg-customer-carnet__actions">
            <FgButton tone="secondary" icon="fa-solid fa-share-nodes" :disabled="isLoading || captureLoading || !qrImage" @click="compartirCarnet">Compartir</FgButton>
            <FgButton icon="fa-solid fa-download" :disabled="isLoading || captureLoading || !qrImage" @click="descargarCarnet">Descargar</FgButton>
        </div>
        <p v-if="captureError" class="fg-error mt-2" role="alert">{{ captureError }}</p>
        <p v-else-if="captureLoading" class="fg-help mt-2" role="status">Preparando la imagen del carnet…</p>
    </div>
</template>
<script>
import QRCodeStyling from "qr-code-styling";
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";

import { encodeBase64UTF8 } from "../../Helpers/Utils.js";

let captureLibraryPromise = null;
function loadCaptureLibrary() {
    return captureLibraryPromise ??= import("html2canvas")
        .then(module => module.default)
        .catch(error => {
            captureLibraryPromise = null;
            throw error;
        });
}

export default {
    name: "CarnetCustomer",
    components: {FgButton, FgListLoading},
    props: {
        customer: {
            type: Object,
            required: false
        }
    },
    data() {
        return {
            qrImage: "",
            isLoading: true,
            qrVersion: 0,
            captureLoading: false,
            captureError: ""
        };
    },
    computed: {
        header() {

            return window?.company?.commercial_name ?? "";

        },
        title() {

            return this.customer?.name ?? "";

        },
        subtitle() {

            return `N° ${this.customer?.document_number ?? ""}`;

        },
        backgroundUrl() {

            return `url('${"/System/assets/img/utils/customers/carnet/2.png"}')`;

        },
        fallbackUrl() {

            return window.ownerApp?.assets?.img?.logotype || "";

        }
    },
    mounted() {

        this.generarQR();

    },
    beforeUnmount() {
        this.qrVersion += 1;
        if(this.qrImage) URL.revokeObjectURL(this.qrImage);
    },
    methods: {
        onImageError(event) {

            event.target.hidden = true;

        },
        generarQR() {

            const version = ++this.qrVersion;
            if(this.qrImage) URL.revokeObjectURL(this.qrImage);
            this.qrImage = "";
            if(this.customer?.id) {

                this.isLoading = true;

                const dataJson = {
                    bp: encodeBase64UTF8(JSON.stringify({id: this.customer?.id ?? ""})),
                    identificator: this.customer?.document_number ?? "",
                    name: this.customer?.name ?? ""
                };

                const logotype = window.company?.logotype;

                const qrConfig = {
                    width: 2000,
                    height: 2000,
                    data: JSON.stringify(dataJson),
                    dotsOptions: {
                        color: "#000000",
                        type: "rounded"
                    },
                    backgroundOptions: {
                        color: "#ffffff"
                    }
                };

                // Solo agregar imagen si existe el logotipo
                if(logotype) {

                    qrConfig.image = "/storage/" + logotype;
                    qrConfig.imageOptions = {
                        crossOrigin: "anonymous",
                        imageSize: 0.30
                    };

                }

                const qr = new QRCodeStyling(qrConfig);

                qr.getRawData("png")
                .then((blob) => {

                    if(version !== this.qrVersion) return;
                    this.qrImage = URL.createObjectURL(blob);

                    this.isLoading = false;

                })
                .catch((error) => {

                    if(version === this.qrVersion) this.isLoading = false;

                });

            }

        },
        async captureCarnetImage() {
            const original = this.$refs.carnet;
            if(!original) throw new Error("card_unavailable");
            const html2canvas = await loadCaptureLibrary();
            if(this.$refs.carnet !== original) throw new Error("card_unavailable");
            const cloned = original.cloneNode(true);
            try {
                document.body.appendChild(cloned);
                const images = Array.from(cloned.querySelectorAll("img"));
                await Promise.all(images.map(image => image.complete ? Promise.resolve() : new Promise(resolve => {image.onload = image.onerror = resolve;})));
                const canvas = await html2canvas(cloned, {scale: 2, useCORS: true, allowTaint: false, backgroundColor: null});
                return await new Promise((resolve, reject) => {
                    canvas.toBlob(blob => blob?.size ? resolve(blob) : reject(new Error("empty_capture")), "image/png");
                });
            }finally {
                cloned.remove();
            }
        },
        downloadCarnetBlob(blob, documentNumber) {
            const url = URL.createObjectURL(blob);
            const link = document.createElement("a");
            try {
                link.href = url;
                link.download = `carnet_${documentNumber}.png`;
                document.body.appendChild(link);
                link.click();
            }finally {
                link.remove();
                // Keep the URL alive while the browser starts consuming the attached download.
                setTimeout(() => URL.revokeObjectURL(url), 30000);
            }
        },
        async runCarnetAction(action) {
            if(this.captureLoading || this.isLoading || !this.qrImage) return;
            this.captureLoading = true;
            this.captureError = "";
            const version = this.qrVersion;
            const customer = {...this.customer};
            try {
                const blob = await this.captureCarnetImage();
                if(version !== this.qrVersion || customer.id !== this.customer?.id) return;
                if(action === "download") {
                    this.downloadCarnetBlob(blob, customer.document_number);
                    return;
                }
                const file = new File([blob], "carnet.png", {type: "image/png"});
                if(!navigator.share || !navigator.canShare?.({files: [file]})) {
                    this.captureError = "Tu navegador no permite compartir archivos. Usa Descargar para guardar el carnet.";
                    return;
                }
                try {
                    await navigator.share({title: "Carnet Digital", text: customer.name, files: [file]});
                }catch(error) {
                    if(error?.name !== "AbortError") this.captureError = "No se pudo compartir el carnet. Puedes usar Descargar para guardarlo.";
                }
            }catch {
                if(version === this.qrVersion) this.captureError = "No se pudo preparar la imagen del carnet. Vuelve a pulsar Compartir o Descargar para intentarlo nuevamente.";
            }finally {
                this.captureLoading = false;
            }
        },
        async compartirCarnet() {
            return this.runCarnetAction("share");
        },
        async descargarCarnet() {
            return this.runCarnetAction("download");
        }
    },
    watch: {
        customer: {
            deep: true,
            handler() {

                this.generarQR();

            }
        }
    }
};
</script>

<style scoped>
.fg-customer-carnet { min-inline-size: 0; }
.carnet-card-entity { position: relative; inline-size: min(100%, 400px); min-inline-size: 0; margin-inline: auto; overflow: hidden; border: 1px solid var(--fg-border); border-radius: var(--fg-panel-radius); background-color: var(--fg-surface); background-size: cover; background-repeat: no-repeat; }
.carnet-header-entity { display: flex; align-items: center; justify-content: space-between; gap: var(--fg-space-3); min-block-size: 56px; padding: var(--fg-space-4); background: linear-gradient(135deg, #176fae, #1a1a35); color: #fff; }
.carnet-header-entity > span { font-size: var(--fg-modal-title-size); font-weight: var(--fg-title-weight); overflow-wrap: anywhere; }
.carnet-watermark-entity { flex: 0 0 auto; max-inline-size: 72px; max-block-size: 32px; object-fit: contain; }
.carnet-content-entity { display: grid; justify-items: center; gap: var(--fg-space-4); padding: var(--fg-space-4); }
.carnet-qr-entity { max-inline-size: 100%; padding: var(--fg-space-2); border: 1px solid var(--fg-border); border-radius: var(--fg-radius); background: #fff; }
.carnet-qr-entity img { display: block; inline-size: min(100%, 320px); block-size: auto; aspect-ratio: 1; }
.carnet-identity-entity { display: grid; gap: var(--fg-space-1); min-inline-size: 0; color: var(--fg-heading); text-align: center; overflow-wrap: anywhere; }
.fg-customer-carnet__actions { display: flex; flex-wrap: wrap; justify-content: center; gap: var(--fg-space-2); margin-block-start: var(--fg-space-4); }
.fg-customer-carnet__actions .fg-button { flex: 0 0 auto; }
</style>
