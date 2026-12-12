import {createApp} from "vue";
import App from "./main.vue";
import Paginator from "@System/Components/Paginator.vue";
import CodeScanner from "@System/Components/CodeScanner.vue";
import StatusBadge from "@System/Components/Generics/StatusBadge.vue";

const root = document.getElementById("app");

createApp(App, {
    publicAttendanceUrl: root.dataset.publicAttendanceUrl,
    publicAttendanceValidity: JSON.parse(root.dataset.publicAttendanceValidity || "null"),
})
    .component("Paginator", Paginator)
    .component("CodeScanner", CodeScanner)
    .component("StatusBadge", StatusBadge)
    .mount(root);
