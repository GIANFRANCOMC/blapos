import axios from "axios";
import * as Alerts from "./Alerts.js";
import * as Utils from "./Utils.js";
import { requestRoute, generalConfig, applyGeneralConfig } from "./Constants.js";
import {currentQueryRoute} from "./ListState.js";
import {validateExportFile} from "./ExportFile.js";

const DEFAULT_GET_TIMEOUT_MS = 20000;

export {emptyPagination} from "./ListState.js";

export function config({entity = "", type = "", extras = null}) {

    let baseRoute = `${requestRoute}`;

    let config = {
        routes: generateRoutes({entity, requestRoute: baseRoute})
    };

    if(Utils.isDefined({value: type})) {

        return config?.routes[type];

    }else {

        return config;

    }

}

export function get({route = "", data = {}, showAlert = false, signal}) {

	return new Promise((resolve, reject) => {

        let requestUrl    = currentQueryRoute(route, data),
            requestConfig = {timeout: DEFAULT_GET_TIMEOUT_MS, ...(signal ? {signal} : {})};

        let params = {...data};

        requestConfig.params = params;

		axios
		.get(requestUrl, requestConfig)
		.then(response => {

            if(signal?.aborted) {
                resolve({bool: false, cancelled: true});
                return;
            }

            applyGeneralConfig(response.data?.config?.generalConfig);

			resolve({data: response.data, bool: true});

		})
        .catch(error => {

            if(signal?.aborted || error?.code === "ERR_CANCELED") {
                resolve({bool: false, cancelled: true});
                return;
            }

            const status = error?.response?.status;
            const errorData = error?.response?.data;
            const errorMessage = error?.code === "ECONNABORTED"
                ? "La consulta tardó demasiado. Intenta nuevamente."
                : errorData?.msg || errorData?.message || error?.message || error;

            if(showAlert) {

                Alerts.swals({show: false});

                if([500].includes(status)) {

                    Alerts.toastrs({type: "error", subtitle: errorData?.message || errorMessage});

                }else {

                    Alerts.toastrs({type: "error", subtitle: errorMessage});

                }

            }

			resolve({data: errorData || {data: [], msg: errorMessage}, bool: false, code: status});

		})
		.finally(() => {

			if(!signal?.aborted) Alerts.tooltips({});

		});

	});

}

export async function download({
    route = "",
    data = {},
    fileName = "reporte.xlsx",
    showAlert = false,
    expectedFormat = null
}) {

    try {

        const response = await axios.get(route, {
            params: {...data},
            responseType: "blob"
        });
        if(expectedFormat) await validateExportFile(response.data, expectedFormat, response.headers?.["content-type"]);
        const objectUrl = window.URL.createObjectURL(response.data);
        const link = document.createElement("a");

        link.href = objectUrl;
        link.download = resolveDownloadFileName(response.headers?.["content-disposition"], fileName);
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(objectUrl);

        return {data: response.data, bool: true};

    }catch(error) {

        const status = error?.response?.status;
        const errorMessage = await resolveBlobErrorMessage(error);

        if(showAlert) {

            Alerts.toastrs({
                type: "error",
                subtitle: errorMessage || "No fue posible descargar el archivo."
            });

        }

        return {
            data: {msg: errorMessage},
            bool: false,
            code: status
        };

    }finally {

        Alerts.tooltips({});

    }

}

export async function downloadExport({format = "Excel", loadingTitle = "Preparando la exportación", successText, showAlert = true, ...request} = {}) {
    Alerts.loading({title: loadingTitle});
    let result;
    try {
        result = await download({...request, showAlert, expectedFormat: format});
    } catch {
        const msg = "Vuelve a intentar la descarga.";
        result = {bool: false, data: {msg}};
        if(showAlert) Alerts.toastrs({type: "error", title: "No se pudo preparar la exportación", subtitle: msg});
    } finally {
        Alerts.close();
    }

    if(result?.bool) await Alerts.showExportReady({format, text: successText});
    return result;
}

function resolveDownloadFileName(contentDisposition, fallback) {

    if(!contentDisposition) return fallback;

    const utf8Match = contentDisposition.match(/filename\*=UTF-8''([^;]+)/i);
    const basicMatch = contentDisposition.match(/filename="?([^";]+)"?/i);
    const encodedName = utf8Match?.[1] ?? basicMatch?.[1];

    if(!encodedName) return fallback;

    try {

        return decodeURIComponent(encodedName);

    }catch(error) {

        return encodedName;

    }

}

async function resolveBlobErrorMessage(error) {

    const responseData = error?.response?.data;

    if(responseData instanceof Blob) {

        try {

            const payload = JSON.parse(await responseData.text());

            return payload?.msg || payload?.message || error?.message;

        }catch(parseError) {

            return error?.message;

        }

    }

    return responseData?.msg || responseData?.message || error?.message;

}

export function post({route = "", data = {}, id = "", formData = null}) {

	return new Promise((resolve, reject) => {

		let requestURL  = route,
			requestData = formData ?? {...data, id};

        if(!Utils.isDefined({value: requestData?.id})) {

            delete requestData.id;

        }

		axios
		.post(requestURL, requestData)
		.then(response => {

			resolve({data: response.data, bool: true});

		})
		.catch(error => {

            const status = error?.response?.status;
            const errorData = error?.response?.data;
            const errorMessage = errorData?.msg || errorData?.message || error?.message || error;

            if([405].includes(status)) {

                resolve({data: {msg: `${errorData?.message || errorMessage} (Code ${status})`}, bool: false, code: status});

            }else if([422].includes(status)) {

                resolve({data: {msg: `${errorData?.message || errorMessage} (Code ${status})`}, errors: errorData?.errors, bool: false, code: status});

            }else if([404].includes(status)) {

                resolve({data: errorData || {msg: errorMessage}, bool: false, code: status});

            }else {

                resolve({data: errorData || {msg: errorMessage}, bool: false, code: status});

            }

		})
		.finally(() => {

			Alerts.tooltips({});

		});

	});

}

export function patch({route = "", data = {}, id = "", formData = null}) {

	return new Promise((resolve, reject) => {

		let requestURL  = Utils.isDefined({value: id}) ? `${route}/${id}` : route,
			requestData = formData ?? {...data, id};

        if(!Utils.isDefined({value: requestData?.id})) {

            delete requestData.id;

        }

        const isFormData = formData !== null;
        const method = isFormData ? "POST" : "PATCH";
        const requestConfig = isFormData  ? { headers: { "Content-Type": "multipart/form-data" } } : { headers: { "Content-Type": "application/json" } };

        if(isFormData) {

			formData.append("_method", "PATCH");

		}

		axios({
            method: method,
            url: requestURL,
            data: requestData,
            headers: requestConfig.headers
        })
		.then(response => {

			resolve({data: response.data, bool: true});

		})
		.catch(error => {

            const status = error?.response?.status;
            const errorData = error?.response?.data;
            const errorMessage = errorData?.msg || errorData?.message || error?.message || error;

            if([405].includes(status)) {

                resolve({data: {msg: `${errorData?.message || errorMessage} (Code ${status})`}, bool: false, code: status});

            }else if([422].includes(status)) {

                resolve({data: {msg: `${errorData?.message || errorMessage} (Code ${status})`}, errors: errorData?.errors, bool: false, code: status});

            }else if([404].includes(status)) {

                resolve({data: errorData || {msg: errorMessage}, bool: false, code: status});

            }else {

                resolve({data: errorData || {msg: errorMessage}, bool: false, code: status});

            }

		})
		.finally(() => {

			Alerts.tooltips({});

		});

	});

}

export function valid({result}) {

    return result?.bool && result?.data?.bool;

}

// Configuración de rutas especiales por entidad
const ENTITY_SPECIAL_ROUTES = {
    dashboard: {
        initData: "initData"
    },
    sales: {
        cancel: "cancel",
        deliveries: "deliveries",
        deliver: "deliveries"
    },
    tracking_subscriptions: {
        cancel: "cancel",
        manual: "manual"
    },
    tracking_attendances: {
        export: "export",
        cancel: "cancel",
        qrCamera: "qrCamera",
        qrScanner: "qrScanner"
    },
    customers: {
        import: "import",
        getSubscriptions: "getSubscriptions",
        registerBiometricFingerprint: "registerBiometricFingerprint"
    },
    assets_management: {
        assignAssetToBranch: "assignAssetToBranch",
        unassignAssetFromBranch: "unassignAssetFromBranch",
        getAssetAssignments: "getAssetAssignments",
        assetInBranch: "assetInBranch",
        assignToUser: "assignToUser",
        unassignToUser: "unassignToUser"
    },
    reports: {
        sale: "sale",
        saleShareLink: "sale/share-link"
    },
    stocks_management: {
        traceability: "traceability",
        stockLevels: "stock-levels",
        summary: "summary",
        alerts: "alerts",
        alertsExport: "alerts/export",
        operationTemplate: "operations/template",
        operationPreview: "operations/preview",
        guides: "guides",
        movements: "movements",
        operations: "operations",
        transfers: "transfers",
        transferAvailability: "transfers/availability"
    },
    "cash-sessions": {
        open: "open",
        close: "close"
    },
    branches: {
        seriesAudit: "series/audit",
        seriesAuditExport: "series/audit/export"
    },
    user_attendances: {
        export: "export",
        weekly: "weekly-summary",
        checkIn: "check-in",
        biometricCheckIn: "biometric/check-in",
        checkOut: "check-out",
        breakStart: "breaks",
        breakEnd: "breaks/end",
        correction: "corrections",
        correctionReview: "corrections"
    },
    users: {
        import: "import",
        password: "password",
        authenticationEvents: "authentication-events",
        registerBiometricFingerprint: "biometric-fingerprints"
    },
    biometric_devices: {
        credentials: "credentials",
        events: "events"
    },
    service_operations: {
        board: "board",
        options: "options",
        floors: "floors",
        stations: "stations",
        sessions: "sessions",
        reports: "reports"
    },
    purchases: {
        receive: "receive",
        cancel: "cancel"
    },
    products: {
        import: "import"
    },
    services: {
        import: "import"
    },
    subscriptions: {
        import: "import"
    },
    brands: {
        import: "import"
    },
    categories: {
        import: "import"
    },
    helpers: {
        searchDocumentNumber: "searchDocumentNumber",
        sendEmail: "sendEmail"
    }
};

export function generateRoutes({entity, requestRoute}) {

    const resourcePaths = {
        cash_registers: "cashRegisters",
        "cash-sessions": "cashRegisters/sessions",
    };
    const resourcePath = resourcePaths[entity] || entity;
    const baseRoutes = {
        consult: `${requestRoute}/${resourcePath}`,
        list: `${requestRoute}/${resourcePath}/list`,
        export: `${requestRoute}/${resourcePath}/export`,
        get: `${requestRoute}/${resourcePath}/get`,
        create: `${requestRoute}/${resourcePath}/create`,
        store: `${requestRoute}/${resourcePath}`,
        update: `${requestRoute}/${resourcePath}`,
        initParams: `${requestRoute}/${resourcePath}/initParams`
    };

    // Agregar rutas especiales si existen
    const specialRoutes = ENTITY_SPECIAL_ROUTES[entity];
    if (specialRoutes) {
        Object.keys(specialRoutes).forEach(key => {
            baseRoutes[key] = `${requestRoute}/${resourcePath}/${specialRoutes[key]}`;
        });
    }

    return baseRoutes;

}

export function routeReport({resource, params = null, extras = null}) {

    let route = `${config({entity: "reports", type: resource})}`;

    const url = new URL(route);
    const searchParams = url.searchParams;

    Object.keys(params).forEach(key => {

        searchParams.append(key, btoa(params[key]));

    });

    if(["reportSale"].includes(extras?.action)) {

        const expirationDate = Utils.addDuration({startDate: new Date(), type: "month", quantity: 3});

        searchParams.append("expdt", btoa(expirationDate));

    }

    return url.toString();

}

export async function saleReportShareUrl({document = null, type = "a4"} = {}) {

    const route = config({entity: "reports", type: "saleShareLink"});
    const response = await get({
        route,
        data: {document, type},
        showAlert: false
    });

    if(valid({result: response}) && response?.data?.data?.url) {

        return response.data.data.url;

    }

    Alerts.toastrs({
        type: "error",
        subtitle: response.code === 403
            ? "Tu perfil no puede exportar este comprobante."
            : response.data?.msg || "No pudimos generar el enlace del comprobante. Intenta nuevamente."
    });
    return null;

}
