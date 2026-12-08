import {createApp} from "vue";
import {initializeFeedback} from "../Shared/feedback.js";
import App from "./App.vue";
import {initializePlatformLoginValidation} from "./loginValidation.js";

initializeFeedback(window.Swal);
const shell = document.getElementById("platform-app");
if(shell) createApp(App, {config: window.PlatformConfig || {}}).mount(shell);
const login = document.getElementById("platform-login-form");
if(login) initializePlatformLoginValidation(login);
