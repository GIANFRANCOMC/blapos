import { createApp } from "vue"

// Components imports
import App from "./main.vue"
import VueSelect from "vue-select";

import InputNumber    from "@System/Components/InputNumber.vue";
import InputText      from "@System/Components/InputText.vue";
import StatusBadge    from "@System/Components/Generics/StatusBadge.vue";
import TableActionsDropdown from "@System/Components/Generics/TableActionsDropdown.vue";

// App creation and mounted
createApp(App)
.component("v-select", VueSelect)
.component("InputNumber", InputNumber)
.component("InputText", InputText)
.component("StatusBadge", StatusBadge)
.component("TableActionsDropdown", TableActionsDropdown)
.mount("#app");
