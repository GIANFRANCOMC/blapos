import {encodeBase64UTF8} from "../../Helpers/StringUtils.js";

const MAX_QR_SIZE = 1024;
const QUIET_ZONE_MODULES = 4;
const MAX_QR_VERSION = 40;
const libraryPromises = new WeakMap();
const defaultLibraryLoader = () => import("qr-code-styling");

/** Preserve the reader's three-field contract, including the original ID type. */
export function buildCustomerCarnetQrData(customer) {
    const id = customer?.id;
    const validId = typeof id === "number"
        ? Number.isSafeInteger(id) && id > 0
        : typeof id === "string" && /^[0-9]{1,20}$/.test(id) && /[1-9]/.test(id);
    if(!validId) throw new TypeError("invalid_customer_qr_id");

    const documentNumber = customer.document_number ?? "";
    const name = customer.name ?? "";
    if(!["string", "number"].includes(typeof documentNumber) || typeof name !== "string") {
        throw new TypeError("invalid_customer_qr_identity");
    }

    const payload = JSON.stringify({
        bp: encodeBase64UTF8(JSON.stringify({id})),
        identificator: documentNumber,
        name
    });

    // The installed encoder uses Latin-1 for Byte mode. ASCII JSON escapes retain
    // every Unicode value after JSON.parse without changing its global encoder.
    return payload.replace(/[\u007f-\uffff]/g, character => `\\u${character.charCodeAt(0).toString(16).padStart(4, "0")}`);
}

function optionsForData(data, version) {
    if(!Number.isInteger(version) || version < 1 || version > MAX_QR_VERSION) {
        throw new RangeError("invalid_customer_qr_version");
    }

    const modules = 17 + version * 4;
    const pixelsPerModule = Math.floor(MAX_QR_SIZE / (modules + QUIET_ZONE_MODULES * 2));
    const size = (modules + QUIET_ZONE_MODULES * 2) * pixelsPerModule;

    return {
        type: "canvas",
        shape: "square",
        width: size,
        height: size,
        margin: QUIET_ZONE_MODULES * pixelsPerModule,
        data,
        qrOptions: {typeNumber: version, mode: "Byte", errorCorrectionLevel: "Q"},
        dotsOptions: {type: "square", color: "#000000", roundSize: true},
        cornersSquareOptions: {type: "square", color: "#000000"},
        cornersDotOptions: {type: "square", color: "#000000"},
        backgroundOptions: {color: "#ffffff"}
    };
}

/** An explicit version gives integer modules and exactly four blank modules. */
export function buildCustomerCarnetQrOptions(customer, version) {
    return optionsForData(buildCustomerCarnetQrData(customer), version);
}

function loadConstructor(loader) {
    if(typeof loader !== "function") throw new TypeError("invalid_customer_qr_loader");
    if(!libraryPromises.has(loader)) {
        const promise = Promise.resolve().then(loader).then(module => {
            const constructor = module?.default ?? module;
            if(typeof constructor !== "function") throw new TypeError("invalid_customer_qr_library");
            return constructor;
        }).catch(error => {
            libraryPromises.delete(loader);
            throw error;
        });
        libraryPromises.set(loader, promise);
    }
    return libraryPromises.get(loader);
}

/** Generate on demand; a failed chunk load remains retryable. No logos cover data. */
export async function createCustomerCarnetQrBlob(customer, {loadLibrary = defaultLibraryLoader, onGenerated} = {}) {
    const data = buildCustomerCarnetQrData(customer);
    if(onGenerated !== undefined && typeof onGenerated !== "function") throw new TypeError("invalid_customer_qr_callback");
    const QRCodeStyling = await loadConstructor(loadLibrary);

    for(let version = 1; version <= MAX_QR_VERSION; version++) {
        const options = optionsForData(data, version);
        let qr;
        try {
            // Capacity overflow is synchronous, before the library creates a canvas.
            qr = new QRCodeStyling(options);
        }catch(error) {
            if(/code length overflow/i.test(typeof error === "string" ? error : error?.message || "")) continue;
            throw error;
        }

        const blob = await qr.getRawData("png");
        if(!(blob instanceof Blob) || blob.type !== "image/png" || !blob.size) {
            throw new Error("empty_customer_qr_png");
        }
        const moduleCount = 17 + version * 4;
        onGenerated?.({
            version,
            moduleCount,
            totalModules: moduleCount + QUIET_ZONE_MODULES * 2,
            size: options.width,
            pixelsPerModule: (options.width - options.margin * 2) / moduleCount,
            quietZoneModules: QUIET_ZONE_MODULES
        });
        return blob;
    }

    throw new RangeError("customer_qr_capacity_exceeded");
}
