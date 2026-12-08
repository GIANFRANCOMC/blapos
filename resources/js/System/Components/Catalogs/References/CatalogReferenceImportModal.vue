<template>
    <FileImportModal
        ref="importModal"
        :modal-id="modalId"
        upload-title="2. Selecciona el archivo"
        :resource="resource"
        :instructions="`${intro} ${internalCodeImportHelp(internalCodePrefix)}`"
        :help="fileHelp"
        :file-validation="fileValidation"
        :import-route="importRoute"
        :template-file-name="templateFileName"
        @imported="$emit('imported', $event)"/>
</template>

<script>
import {internalCodeImportHelp} from "@System/Helpers/InternalCodes.js";
import FileImportModal from "@System/Components/Generics/FileImportModal.vue";

export default {
    name: "CatalogReferenceImportModal",
    components: {FileImportModal},
    emits: ["imported"],
    props: {
        internalCodePrefix: {type: String, default: ""},
        modalId: {type: String, required: true},
        resource: {type: String, required: true},
        templateFileName: {type: String, required: true},
        importRoute: {type: String, required: true},
        intro: {type: String, default: "Completa el nombre de cada registro en la plantilla."},
        fileValidation: {type: Object, default: null}
    },
    computed: {
        fileHelp() {
            const maxRows = this.fileValidation?.maxRows;
            return Number.isSafeInteger(maxRows) && maxRows > 0 ? "Usa un archivo Excel o CSV de hasta " + maxRows + " registros." : "Usa la plantilla de importación.";
        }
    },
    methods: {
        internalCodeImportHelp,
        open() {
            this.$refs.importModal.open();
        }
    }
};
</script>
