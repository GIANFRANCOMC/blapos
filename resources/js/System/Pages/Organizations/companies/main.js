import {createApp} from "vue";
import App from "./main.vue";
import "../../../../../css/System/Pages/Organizations/companies/skeleton.css";

const companyRoot = document.getElementById("app");
createApp(App, {brandingPreviewUrls: {
    login_image: companyRoot.dataset.loginImageUrl,
    combinationmark: companyRoot.dataset.combinationMarkUrl
}}).mount(companyRoot);
