import { createApp } from "vue"

// Components imports
import App from "./main.vue"

import InputDate      from "@System/Components/InputDate.vue";
import InputSlot      from "@System/Components/InputSlot.vue";
import InputText      from "@System/Components/InputText.vue";
import InputTextArea  from "@System/Components/InputTextArea.vue";
import CarnetCustomer from "@System/Components/Customers/CarnetCustomer.vue";


// App creation and mounted
createApp(App)
.component("InputDate", InputDate)
.component("InputSlot", InputSlot)
.component("InputText", InputText)
.component("InputTextArea", InputTextArea)
.component("CarnetCustomer", CarnetCustomer)
.mount("#app");
