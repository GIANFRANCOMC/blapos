import {createApp} from "vue";
import App from "./main.vue";

const root = document.getElementById("app");
createApp(App, {companyLogo: root.dataset.companyLogo}).mount(root);
