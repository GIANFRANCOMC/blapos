import * as Alerts from "@System/Helpers/Alerts.js";
import * as Requests from "@System/Helpers/Requests.js";

export async function downloadCatalogList({resource, route, filters, fileName, total = null, scope = null, compactConfirmation = true, performDownload = null}) {
    if(performDownload !== null && typeof performDownload !== "function") throw new TypeError("invalid_catalog_download_action");
    const appliedFilters = {...filters};
    const word = appliedFilters.word?.trim();
    const status = appliedFilters.status;
    const statusLabel = status === "active" ? "Activo" : status === "inactive" ? "Inactivo" : "";
    const description = scope?.description ?? (statusLabel
        ? `El Excel incluye ${word ? `los resultados de la búsqueda «${word}»` : "los registros"} con estado «${statusLabel}».`
        : word
        ? `El Excel incluye todos los resultados de la búsqueda «${word}».`
        : `El Excel incluye el listado completo de ${resource}.`);
    const label = scope?.label ?? [total != null ? `${total} ${resource}` : null, statusLabel ? "Filtros aplicados" : word ? "Resultados de búsqueda" : "Listado completo"].filter(Boolean).join(" · ");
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

    return Requests.downloadExport({route, data: appliedFilters, fileName,
        loadingTitle: `Preparando el Excel de ${resource}`,
        successText: `Consulta el Excel de ${resource} en las descargas del navegador.`});
}
