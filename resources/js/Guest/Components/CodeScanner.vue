<template>
    <div class="fg-guest-code-scanner">
        <select v-model="selectedCameraId" class="form-select mb-2" v-if="cameras.length > 1">
            <option v-for="camera in cameras" :key="camera.id" :value="camera.id">
                {{ camera.label || `Cámara ${camera.id}` }}
            </option>
        </select>

        <div ref="scannerContainer" class="fg-guest-code-scanner__box"></div>

        <div v-if="cameras.length > 0 && showControls" :class="['d-flex gap-2', isScanning ? 'mt-2' : '']">
            <button @click="startScanner()" v-if="!isScanning" type="button" class="btn btn-success btn-sm d-inline-flex align-items-center gap-2 waves-effect fg-guest-code-scanner__start">
                <AttendanceScannerIcon/>
                <span>Escanear QR</span>
            </button>
            <button @click="stopScanner()" v-if="isScanning" type="button" class="btn btn-danger btn-sm waves-effect">
                <i class="fa-solid fa-stop" aria-hidden="true"></i>
                <span class="ms-2">Detener escáner</span>
            </button>
        </div>

        <FgListLoading v-if="checkingCameras" label="Buscando cámaras disponibles…"/>
        <FgEmptyState v-else-if="cameraError" state="error"
            title="No pudimos consultar las cámaras" :description="cameraError"/>
        <FgEmptyState v-else-if="!cameras.length" illustration="devices"
            title="No se detectó una cámara disponible"
            description="Conecta una cámara o abre el enlace en un dispositivo con cámara para escanear tu QR."/>
    </div>
</template>

<script>
import FgEmptyState from "@System/Components/Figma/FgEmptyState.vue";
import FgListLoading from "@System/Components/Figma/FgListLoading.vue";
import AttendanceScannerIcon from "@/Shared/AttendanceScannerIcon.vue";
import * as Alerts from "../Helpers/Alerts.js";

export default {
    name: "CodeScanner",
    components: {FgEmptyState, FgListLoading, AttendanceScannerIcon},
    emits: ["result"],
    props: {
        showControls: {
            type: Boolean,
            default: true
        },
        qrbox: {
            type: Number,
            default: 250
        },
        fps: {
            type: Number,
            default: 10
        },
        limitScan: {
            type: Number,
            default: -1
        },
        canProcess: {
            type: Boolean,
            default: true
        }
    },
    data() {
        return {
            scanner: null,
            isScanning: false,
            counterScan: 0,
            cameras: [],
            checkingCameras: true,
            cameraError: "",
            selectedCameraId: null
        };
    },
    computed: {
        canScan() {
            return this.limitScan === -1 || this.counterScan < this.limitScan;
        }
    },
    methods: {
        async startScanner() {
            if(!window.Html5Qrcode) {
                Alerts.generateAlert({
                    type: "error",
                    msgContent: "No se pudo cargar el lector QR. Actualiza la página e intenta nuevamente."
                });
                return;
            }

            const config = {
                fps: this.fps,
                qrbox: {width: this.qrbox, height: this.qrbox}
            };
            const scannerId = this.$refs.scannerContainer.id || "html5qr-code";

            if(!this.scanner) this.scanner = new window.Html5Qrcode(scannerId);

            if(this.cameras.length === 0) {
                Alerts.generateAlert({type: "error", msgContent: "No se detectaron cámaras."});
                return;
            }

            try {
                await this.scanner.start(
                    this.selectedCameraId,
                    config,
                    (decodedText, decodedResult) => {
                        if(!this.canProcess) return;

                        if(this.limitScan !== -1) this.counterScan++;

                        this.$emit("result", decodedText, decodedResult);

                        if(!this.canScan) this.stopScanner();
                    }
                );

                this.isScanning = true;
            }catch(error) {
                console.error("Error al iniciar escáner", error);
                Alerts.generateAlert({
                    type: "error",
                    msgContent: "No pudimos iniciar la cámara. Revisa los permisos del navegador."
                });
            }
        },
        stopScanner() {
            if(!this.scanner || !this.isScanning) return;

            this.scanner.stop()
                .then(() => {
                    this.isScanning = false;
                })
                .catch(error => {
                    console.error("Error al detener escáner", error);
                });
        },
        decrementScanCounter() {
            if(this.limitScan !== -1 && this.counterScan > 0) this.counterScan--;
        }
    },
    mounted() {
        if(!this.$refs.scannerContainer.id) this.$refs.scannerContainer.id = "html5qr-code";

        if(!window.Html5Qrcode) {
            this.cameraError = "No se cargó el lector QR. Actualiza la página para intentarlo de nuevo.";
            this.checkingCameras = false;
            return;
        }

        window.Html5Qrcode
            .getCameras()
            .then(cameras => {
                this.cameras = cameras;

                if(cameras.length > 0) {
                    const backCameras = cameras.filter(camera => camera.label.toLowerCase().includes("back"));
                    this.selectedCameraId = backCameras.length > 0 ? backCameras[0].id : cameras[0].id;
                }
            })
            .catch(error => {
                if(error?.name === "NotFoundError") return;
                console.error("Error al obtener cámaras:", error);
                this.cameraError = "Revisa los permisos de cámara del navegador y vuelve a cargar la página.";
            })
            .finally(() => {
                this.checkingCameras = false;
            });
    },
    watch: {
        selectedCameraId(newValue, oldValue) {
            if(this.isScanning && newValue !== oldValue) this.stopScanner();
        }
    }
};
</script>
