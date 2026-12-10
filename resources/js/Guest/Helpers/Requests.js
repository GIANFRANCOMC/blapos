import axios from "axios";
import * as Alerts from "./Alerts.js";
import * as Utils from "./Utils.js";
import {requestRoute} from "./Constants.js";
import {requestErrorMessage} from "../../Shared/RequestError.js";

export function route() {

    return requestRoute;

}

export function config({entity = "", onlyBase = false}) {
    if(onlyBase) return route();

    const paths = window.guestRoutes?.[entity] ?? {};
    const routes = Object.fromEntries(Object.entries(paths).map(([name, path]) => [name, new URL(path, route()).href]));
    return {routes};
}

export function get({route = "", data = {}, showAlert = false}) {

	return new Promise((resolve, reject) => {

		let requestUrl    = route,
            requestConfig = {};

        let params = {...data};

        requestConfig.params = params;

		axios
		.get(requestUrl, requestConfig)
		.then(response => {

			resolve({data: response.data, bool: true});

		})
		.catch(error => {

            const message = requestErrorMessage(error, "No se pudo completar la consulta.");
            if(showAlert) {
                Alerts.toastrs({type: "error", subtitle: message});
            }

			resolve({
                data: error?.response?.data || {data: [], msg: message},
                bool: false,
                status: error?.response?.status
            });

		})
		.finally(() => {

			Alerts.tooltips({});

		});

	});

}

export function post({route = "", data = {}, id = "", formData = null}) {

    return write("post", route, data, id, formData);

}

export function patch({route = "", data = {}, id = "", formData = null}) {

    return write("patch", `${route}/${id}`, data, id, formData);

}

function write(method, url, data, id, formData) {
    const payload = formData ?? {...data, id};
    if(!Utils.isDefined({value: payload.id})) delete payload.id;

    return new Promise(resolve => {
        axios[method](url, payload)
            .then(response => resolve({data: response.data, bool: true}))
            .catch(error => {
                const status = error?.response?.status;
                const responseData = error?.response?.data;
                const message = requestErrorMessage(error);

                if(status === 405) return resolve({data: {msg: `${message} (Código ${status})`}, bool: false});
                if(status === 422) return resolve({data: {...responseData, msg: `${message} (Código ${status})`}, errors: responseData?.errors, bool: false});
                return resolve({data: responseData || {msg: message}, bool: false});
            })
            .finally(() => Alerts.tooltips({}));
    });
}

export function valid({result}) {

    return result?.bool && result?.data?.bool;

}
