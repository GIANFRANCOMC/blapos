<template>
    <InitialLoadTransition>
        <PageSkeleton v-if="initialLoading"/>
        <div v-else class="fg-page-content">
    <main class="fg-guest-section fg-guest-attendance">
        <div class="fg-guest-container fg-guest-attendance__grid">
            <aside class="fg-guest-attendance__context">
                <img :src="companyLogo" :alt="companyName" class="fg-guest-attendance__logo">
                <div class="fg-guest-access fg-guest-attendance__location" aria-current="page">
                    <span class="fg-guest-access__icon"><AttendanceScannerIcon/></span>
                    <span>Escáner de asistencia</span>
                </div>
                <h1>Escanea tu carnet</h1>
                <p>Este enlace solo funciona para la sucursal indicada y durante el tiempo autorizado por la empresa.</p>

                <div class="fg-guest-attendance__branch">
                    <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                    <div>
                        <strong>{{ access.branch_name || branch.name }}</strong>
                        <span v-if="access.branch_address || branch.address">{{ access.branch_address || branch.address }}</span>
                    </div>
                </div>

                <div class="fg-guest-attendance__expires" v-if="expiresAtLabel">
                    <span>Enlace vigente hasta (hora de Lima)</span>
                    <strong>{{ expiresAtLabel }}</strong>
                </div>
            </aside>

            <section class="fg-guest-card fg-guest-attendance__scanner">
                <div class="fg-guest-scanner-state" :class="scannerStateClass">
                    <i :class="scannerStateIcon" aria-hidden="true"></i>
                    <div>
                        <strong>{{ scannerStateTitle }}</strong>
                        <span>{{ scannerStateMessage }}</span>
                    </div>
                </div>

                <CodeScanner
                    ref="scannerQr"
                    :showControls="true"
                    :qrbox="270"
                    :fps="20"
                    :limitScan="-1"
                    :canProcess="!processing"
                    @result="onScanCustomer"/>

                <p class="fg-guest-help mt-3 mb-0">
                    Si el lector no reconoce el código, ajusta la distancia, mejora la luz o solicita apoyo al personal.
                </p>
            </section>
        </div>
    </main>
        </div>
    </InitialLoadTransition>
</template>

<script>
import InitialPageMixin from "@System/Helpers/InitialPageMixin.js";
import CodeScanner from "../../Components/CodeScanner.vue";
import AttendanceScannerIcon from "@/Shared/AttendanceScannerIcon.vue";
import {formatAttendanceExpiry} from "@/Shared/AttendanceExpiry.js";
import * as Constants from "../../Helpers/Constants.js";
import * as Requests from "../../Helpers/Requests.js";
import * as Utils from "../../Helpers/Utils.js";

export default {
    components: {CodeScanner, AttendanceScannerIcon},
    mixins: [InitialPageMixin],
    props: {
        companyLogo: {type: String, required: true}
    },
    data() {
        return {
            processing: false,
            scannerState: "ready",
            scannerMessage: "Coloca el QR frente a la cámara para registrar tu asistencia.",
            config: {
                ...Constants.generalConfig,
                entity: {
                    ...Requests.config({entity: "tracking_attendances"})
                }
            }
        };
    },
    async mounted() {
        await this.loadInitialParams(() => this.initParams());
    },
    methods: {
        async initParams() {
            const initParams = await Requests.get({
                route: this.config.entity.routes.initParams,
                data: {page: "main"},
                showAlert: true
            });

            return Requests.valid({result: initParams});
        },
        async onScanCustomer(decodedText, decodedResult) {
            if(this.processing) return;

            try {
                Utils.playSound("attendances/scan.mp3");
                const raw = JSON.parse(decodedResult?.result?.text || decodedText || "{}");
                const decodedPayload = Utils.decodeBase64UTF8(raw?.bp || "");
                const payload = JSON.parse(decodedPayload || "{}");
                const customerId = parseInt(payload?.id);

                if(!customerId) {
                    this.showScanProblem("No pudimos leer el carnet. Intenta nuevamente.");
                    return;
                }

                this.processing = true;
                this.scannerState = "processing";
                this.scannerMessage = "Estamos validando la membresía y la sucursal autorizada.";

                const result = await Requests.post({
                    route: this.config.entity.routes.qrCamera,
                    data: {
                        branch_id: this.access.branch_id || this.branch.id,
                        customers: [{customer_id: customerId}]
                    }
                });

                const attendance = result.data?.attendances?.[0] || null;

                if(Requests.valid({result}) && (!attendance || attendance.bool)) {
                    this.scannerState = "success";
                    this.scannerMessage = attendance?.msg || result.data?.msg || "Asistencia registrada correctamente.";
                }else {
                    this.scannerState = "error";
                    this.scannerMessage = attendance?.msg || result.data?.msg || "No se pudo registrar la asistencia.";
                }
            }catch(error) {
                this.showScanProblem("El QR no corresponde a un carnet válido para este registro.");
            }finally {
                setTimeout(() => {
                    this.processing = false;
                    if(this.scannerState !== "ready") {
                        this.scannerState = "ready";
                        this.scannerMessage = "Puedes escanear el siguiente carnet.";
                    }
                }, 2500);
            }
        },
        showScanProblem(message) {
            this.$refs.scannerQr?.decrementScanCounter?.();
            this.scannerState = "warning";
            this.scannerMessage = message;
        }
    },
    computed: {
        company() {
            return this.config.essential.company || {};
        },
        branch() {
            return this.config.essential.branch || {};
        },
        access() {
            return this.config.essential.publicAttendanceAccess || {};
        },
        companyName() {
            return this.company.commercial_name || this.company.legal_name || "Empresa";
        },
        expiresAtLabel() {
            const expiresAt = this.access.expires_at;
            if(!Number.isSafeInteger(expiresAt) || expiresAt <= 0) return "";

            return formatAttendanceExpiry(new Date(expiresAt * 1000));
        },
        scannerStateClass() {
            return `is-${this.scannerState}`;
        },
        scannerStateIcon() {
            return {
                ready: "fa-solid fa-qrcode",
                processing: "fa-solid fa-spinner fa-spin",
                success: "fa-solid fa-circle-check",
                warning: "fa-solid fa-triangle-exclamation",
                error: "fa-solid fa-circle-xmark"
            }[this.scannerState] || "fa-solid fa-qrcode";
        },
        scannerStateTitle() {
            return {
                ready: "Listo para escanear",
                processing: "Validando asistencia",
                success: "Registro aceptado",
                warning: "Revisa el QR",
                error: "No se registró"
            }[this.scannerState] || "Listo para escanear";
        },
        scannerStateMessage() {
            return this.scannerMessage;
        }
    }
};
</script>
