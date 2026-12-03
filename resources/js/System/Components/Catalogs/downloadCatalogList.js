import * as Alerts from "@System/Helpers/Alerts.js";
import * as Requests from "@System/Helpers/Requests.js";

export async function downloadCatalogList({resource, route, filters, fileName, total = null, scope = null, compactConfirmation = false, performDownload = null}) {
    if(performDownload !== null && typeof performDownload !== "function") throw new TypeError("invalid_catalog_download_action");
    const appliedFilters = {...filters};
    const word = appliedFilters.word?.trim();
    const description = scope?.description ?? (word
        ? `El Excel incluye todos los resultados de la búsqueda «${word}».`
        : `El Excel incluye el listado completo de ${resource}.`);
    const label = scope?.label ?? [total != null ? `${total} ${resource}` : null, word ? "Resultados de búsqueda" : "Listado completo"].filter(Boolean).join(" · ");
    const confirmed = await Alerts.confirmAction({
        title: compactConfirmation ? `Exportar ${resource}` : `¿Exportar ${resource}?`,
        text: description,
        confirmButtonText: `Exportar ${resource}`,
        actionIcon: "export",
        ...(compactConfirmation ? {showConfirmIcon: false} : {scope: label})
    });
    if(!confirmed) return;

    // A background export owns its progress and result; queuing is not a download.
    if(performDownload) return performDownload({route, data: appliedFilters, fileName, showAlert: true});

    Alerts.loading({title: `Preparando el Excel de ${resource}`});
    let result;
    try {
        result = await Requests.download({route, data: appliedFilters, fileName, showAlert: true});
    } catch {
        Alerts.toastrs({type: "error", title: "No se pudo preparar el Excel", subtitle: "Vuelve a intentar la descarga."});
    } finally {
        Alerts.close();
    }

    if(result?.bool) Alerts.toastrs({type: "success", title: "Descarga iniciada", subtitle: `Consulta el Excel de ${resource} en las descargas del navegador.`});
}
