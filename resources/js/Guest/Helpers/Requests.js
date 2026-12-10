import axios from "axios";
import * as Alerts from "./Alerts.js";
import * as Utils from "./Utils.js";
import {requestRoute} from "./Constants.js";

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

            if(showAlert) {

                if([500].includes(error?.response?.status)) {

                    Alerts.toastrs({type: "error", subtitle: error?.response?.data?.message});

                }else {

                    Alerts.toastrs({type: "error", subtitle: error});

                }

            }

			resolve({
                data: error?.response?.data || {data: [], msg: error?.message || "No se pudo completar la consulta."},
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
                const message = responseData?.msg || responseData?.message || error?.message || "No se pudo completar la solicitud.";

                if(status === 405) return resolve({data: {msg: `${message} (Code ${status})`}, bool: false});
                if(status === 422) return resolve({data: {...responseData, msg: `${message} (Code ${status})`}, errors: responseData?.errors, bool: false});
                return resolve({data: responseData || {msg: message}, bool: false});
            })
            .finally(() => Alerts.tooltips({}));
    });
}

export function valid({result}) {

    return result?.bool && result?.data?.bool;

}
