const exportMimeTypes = {
    Excel: ["application/vnd.openxmlformats-officedocument.spreadsheetml.sheet", "application/zip", "application/x-zip-compressed"],
    CSV: ["text/csv", "application/csv", "text/comma-separated-values"],
    PDF: ["application/pdf"]
};

export async function validateExportFile(file, format, contentType = file?.type) {
    const mimeType = String(contentType || file?.type || "").split(";", 1)[0].trim().toLowerCase();
    const genericBinary = !mimeType || mimeType === "application/octet-stream";
    if(file instanceof Blob && file.size > 0 && (exportMimeTypes[format]?.includes(mimeType) || (format !== "CSV" && genericBinary))) {
        if(format === "Excel") {
            const signature = new Uint8Array(await file.slice(0, 4).arrayBuffer());
            if(signature[0] === 0x50 && signature[1] === 0x4b && signature[2] === 0x03 && signature[3] === 0x04) return;
        } else if(format === "PDF") {
            if(await file.slice(0, 5).text() === "%PDF-") return;
        } else if(format === "CSV") {
            const beginning = (await file.slice(0, 256).text()).trimStart();
            if(beginning && !/^(?:<!|<\?xml|<html|<head|<body|[\[{])/i.test(beginning)) return;
        }
    }

    const message = `No se recibió un archivo ${format} válido. Vuelve a intentar la descarga.`;
    throw Object.assign(new Error(message), {publicMessage: message});
}
