import {createApp} from "vue";
import App from "./main.vue";

const root = document.getElementById("app");
createApp(App, {formLimits: JSON.parse(root.dataset.formLimits)}).mount(root);
