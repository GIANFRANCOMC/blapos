import axios from "axios";
import * as Alerts from "./Alerts.js";
import {requestRoute} from "./Constants.js";
import {requestErrorMessage} from "../../Shared/RequestError.js";

export function config({entity}) {
    const paths = window.guestRoutes?.[entity] ?? {};
    const routes = Object.fromEntries(Object.entries(paths).map(([name, path]) => [name, new URL(path, requestRoute).href]));
    return {routes};
}

export async function get({route = "", data = {}, showAlert = false, signal}) {
    try {
        const response = await axios.get(route, {params: {...data}, signal});
        return {data: response.data, bool: true};
    } catch(error) {
        const message = requestErrorMessage(error, "No se pudo completar la consulta.");
        if(showAlert && !signal?.aborted) {
            Alerts.toastrs({type: "error", subtitle: message});
        }
        return {
            data: error?.response?.data || {data: [], msg: message},
            bool: false,
            status: error?.response?.status
        };
    } finally {
        if(!signal?.aborted) Alerts.tooltips({});
    }
}

export async function post({route, data = {}, formData = null}) {
    try {
        const response = await axios.post(route, formData ?? data);
        return {data: response.data, bool: true};
    }catch(error) {
        const status = error?.response?.status;
        const responseData = error?.response?.data;
        const message = requestErrorMessage(error);

        if(status === 405) return {data: {msg: `${message} (Código ${status})`}, bool: false};
        if(status === 422) return {data: {...responseData, msg: `${message} (Código ${status})`}, errors: responseData?.errors, bool: false};
        return {data: responseData || {msg: message}, bool: false};
    }finally {
        Alerts.tooltips({});
    }
}

export function valid({result}) {

    return result?.bool && result?.data?.bool;

}
