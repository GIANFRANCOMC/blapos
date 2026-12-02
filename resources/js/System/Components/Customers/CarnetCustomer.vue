<template>
    <div class="fg-customer-carnet">
        <div ref="carnet" class="carnet-card-entity">
            <div class="carnet-header-entity">
                <span class="carnet-card__eyebrow">Carnet digital</span>
                <strong class="carnet-card__company">{{ header || 'Blapos' }}</strong>
            </div>
            <div class="carnet-content-entity">
                <div class="carnet-card__qr-stage" :aria-busy="isLoading || undefined">
                    <FgListLoading v-if="isLoading" label="Generando el código QR…"/>
                    <div v-else-if="qrImage" class="carnet-qr-entity"><img :src="qrImage" :alt="`Código QR del carnet de ${title}`" width="288" height="288" @error="onQrImageError"/></div>
                    <div v-else class="carnet-card__error" role="alert"><strong>No se pudo generar el QR</strong><p>{{ qrError || 'Vuelve a intentarlo para preparar el carnet.' }}</p></div>
                </div>
                <div class="carnet-identity-entity">
                    <strong>{{ title }}</strong>
                    <span class="carnet-card__document"><span>{{ documentTypeLabel }}</span><span aria-hidden="true">·</span><span>{{ customer?.document_number || 'Sin documento' }}</span></span>
                </div>
                <p v-if="qrImage && !isLoading" class="carnet-card__instruction">Presenta este código para identificar al cliente.</p>
            </div>
            <div class="carnet-card__footer"><span class="carnet-card__brand">Blapos<span aria-hidden="true">.</span></span><span>Identificación de clientes</span></div>
        </div>
        <div class="fg-customer-carnet__actions">
            <FgButton v-if="!isLoading && !qrImage" tone="secondary" @click="generarQR">Volver a generar QR</FgButton>
            <template v-else>
                <FgButton tone="secondary" icon="fa-solid fa-share-nodes" :disabled="isLoading || captureLoading || !qrImage" @click="compartirCarnet">Compartir</FgButton>
                <FgButton icon="fa-solid fa-download" :disabled="isLoading || captureLoading || !qrImage" @click="descargarCarnet">Descargar</FgButton>
            </template>
        </div>
        <p v-if="captureError" class="fg-error mt-2" role="alert">{{ captureError }}</p>
        <p v-else-if="captureLoading" class="fg-help mt-2" role="status">Preparando la imagen del carnet…</p>
    </div>
</template>
<script>
import FgButton from "@System/Components/Figma/FgButton.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import {createCustomerCarnetQrBlob} from "./customerCarnetQr.js";
import {repaintCarnetQr} from "./customerCarnetCapture.js";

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
            qrError: "",
            qrRaster: null,
            isLoading: true,
            qrVersion: 0,
            captureLoading: false,
            captureError: ""
        };
    },
    computed: {
        header() {

            return typeof window === "undefined" ? "Blapos" : window.company?.commercial_name || window.company?.legal_name || "Blapos";

        },
        title() {

            return this.customer?.name ?? "";

        },
        documentTypeLabel() {
            const type = this.customer?.identity_document_type;
            return type?.label || type?.name || "Documento";
        },
        qrContentKey() {
            return JSON.stringify([this.customer?.id ?? null, this.customer?.document_number ?? "", this.customer?.name ?? ""]);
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
        onQrImageError(event) {
            if(event.target?.src !== this.qrImage) return;
            this.qrVersion += 1;
            URL.revokeObjectURL(this.qrImage);
            this.qrImage = "";
            this.qrRaster = null;
            this.isLoading = false;
            this.qrError = "No se pudo mostrar el código. Vuelve a generarlo.";
        },
        async generarQR() {

            const version = ++this.qrVersion;
            if(this.qrImage) URL.revokeObjectURL(this.qrImage);
            this.qrImage = "";
            this.qrRaster = null;
            this.qrError = "";
            this.captureError = "";
            if(!this.customer?.id) {
                this.isLoading = false;
                this.qrError = "No se encontró la identificación del cliente.";
                return;
            }
            this.isLoading = true;
            try {
                let raster = null;
                const blob = await createCustomerCarnetQrBlob(
                    {id: this.customer.id, document_number: this.customer.document_number, name: this.customer.name},
                    {onGenerated: metadata => {raster = metadata;}}
                );
                if(version !== this.qrVersion) return;
                this.qrRaster = raster;
                this.qrImage = URL.createObjectURL(blob);
            } catch {
                if(version === this.qrVersion) this.qrError = "Vuelve a intentarlo para preparar el código del carnet.";
            } finally {
                if(version === this.qrVersion) this.isLoading = false;
            }

        },
        async captureCarnetImage() {
            const original = this.$refs.carnet;
            if(!original) throw new Error("card_unavailable");
            const raster = this.qrRaster;
            if(!raster?.totalModules) throw new Error("qr_unavailable");
            const html2canvas = await loadCaptureLibrary();
            if(this.$refs.carnet !== original) throw new Error("card_unavailable");
            const cloned = original.cloneNode(true);
            try {
                Object.assign(cloned.style, {inlineSize: "400px", maxInlineSize: "none", position: "fixed", left: "-10000px", top: "0", pointerEvents: "none"});
                cloned.setAttribute("aria-hidden", "true");
                cloned.inert = true;
                document.body.appendChild(cloned);
                await document.fonts?.ready;
                const images = Array.from(cloned.querySelectorAll("img"));
                await Promise.all(images.map(image => image.complete ? Promise.resolve() : new Promise(resolve => {image.onload = image.onerror = resolve;})));
                let qrLayer = null;
                const scale = 3;
                const canvas = await html2canvas(cloned, {
                    scale, windowWidth: 1280, useCORS: true, allowTaint: false, backgroundColor: "#ffffff",
                    onclone: (_document, card) => {
                        const image = card.querySelector(".carnet-qr-entity img");
                        if(!image) throw new Error("qr_unavailable");
                        const origin = card.getBoundingClientRect();
                        const bounds = image.getBoundingClientRect();
                        qrLayer = {image, bounds: {
                            left: (bounds.left - origin.left) * scale, top: (bounds.top - origin.top) * scale,
                            width: bounds.width * scale, height: bounds.height * scale, totalModules: raster.totalModules
                        }};
                    }
                });
                if(!qrLayer) throw new Error("qr_unavailable");
                repaintCarnetQr(canvas, qrLayer.image, qrLayer.bounds);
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
            const contentKey = this.qrContentKey;
            const customer = {...this.customer};
            try {
                const blob = await this.captureCarnetImage();
                if(version !== this.qrVersion || contentKey !== this.qrContentKey || customer.id !== this.customer?.id) return;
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
        qrContentKey: {
            handler() {

                this.generarQR();

            }
        }
    }
};
</script>

<style scoped>
.fg-customer-carnet { min-inline-size: 0; }
.carnet-card-entity { --fg-carnet-name-size: 20px; position: relative; inline-size: min(100%, 400px); min-inline-size: 0; margin-inline: auto; overflow: hidden; border: 1px solid var(--fg-border); border-radius: var(--fg-panel-radius); background: var(--fg-surface); color: var(--fg-text); font-family: var(--fg-font); }
.carnet-header-entity { position: relative; display: grid; align-content: center; gap: var(--fg-space-1); min-block-size: 64px; padding: var(--fg-space-3) var(--fg-space-6); background: var(--fg-heading); color: var(--fg-surface); }
.carnet-header-entity::after { content: ""; position: absolute; inset-block-end: 0; inset-inline-start: var(--fg-space-6); inline-size: 48px; block-size: 3px; background: var(--fg-orange); }
.carnet-card__eyebrow { font-size: var(--fg-small-size); line-height: 1.2; letter-spacing: .08em; text-transform: uppercase; }
.carnet-card__company { min-inline-size: 0; font-size: var(--fg-modal-title-size); line-height: 1.3; font-weight: var(--fg-title-weight); overflow-wrap: anywhere; }
.carnet-content-entity { display: grid; justify-items: center; gap: var(--fg-space-3); padding: var(--fg-space-4) var(--fg-space-6); background: #fff; }
.carnet-identity-entity { display: grid; gap: var(--fg-space-1); inline-size: 100%; min-inline-size: 0; color: var(--fg-heading); text-align: center; overflow-wrap: anywhere; }
.carnet-identity-entity > strong { font-size: var(--fg-carnet-name-size); line-height: 1.2; font-weight: var(--fg-title-weight); }
.carnet-card__document { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: var(--fg-space-2); color: var(--fg-muted); font-size: var(--fg-body-size); line-height: 1.35; }
.carnet-card__qr-stage { display: grid; place-items: center; inline-size: 100%; min-inline-size: 0; min-block-size: 288px; background: #fff; }
.carnet-qr-entity { inline-size: min(100%, 288px); min-inline-size: 0; background: #fff; }
.carnet-qr-entity img { display: block; inline-size: 100%; block-size: auto; aspect-ratio: 1; image-rendering: pixelated; }
.carnet-card__instruction { max-inline-size: 280px; margin: 0; color: var(--fg-muted); font-size: var(--fg-help-size); line-height: 1.35; text-align: center; }
.carnet-card__error { display: grid; gap: var(--fg-space-2); max-inline-size: 260px; color: var(--fg-heading); font-size: var(--fg-body-size); text-align: center; }
.carnet-card__error > p { margin: 0; color: var(--fg-muted); }
.carnet-card__footer { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--fg-space-2); padding: var(--fg-space-2) var(--fg-space-6); border-block-start: 1px solid var(--fg-border); color: var(--fg-muted); font-size: var(--fg-small-size); line-height: 1.35; }
.carnet-card__brand { color: var(--fg-primary); font-size: var(--fg-section-size); font-weight: var(--fg-title-weight); }
.carnet-card__brand > span { color: var(--fg-orange); }
.fg-customer-carnet__actions { display: flex; flex-wrap: wrap; justify-content: center; gap: var(--fg-space-2); margin-block-start: var(--fg-space-4); }
.fg-customer-carnet__actions .fg-button { flex: 0 0 auto; }
@media (max-width: 460px) {
    .carnet-header-entity { padding-inline: var(--fg-space-3); }
    .carnet-header-entity::after { inset-inline-start: var(--fg-space-3); }
    .carnet-content-entity { padding-inline: var(--fg-space-2); }
    .carnet-card__qr-stage { min-block-size: 240px; }
    .carnet-card__footer { padding-inline: var(--fg-space-3); }
}
</style>
