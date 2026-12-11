import { requestRoute } from "./Constants.js";

export function swals({show = true} = {}) {

    if(show) {

        Swal.fire({
            allowEscapeKey: false,
            html: `
                <style>
                    @keyframes fadeInOutSwal {
                        0%, 100% { opacity: 0.2; }
                        50% { opacity: 1; }
                    }

                    .swal-logo {
                        width: 100px;
                        animation: fadeInOutSwal 2s infinite;
                        display: block;
                        margin: 10px auto;
                    }
                </style>
                <span class="h5">Guardando formulario. Este proceso puede tomar algunos segundos, por favor espere.</span>
                <img src='${requestRoute}/System/assets/img/utils/spin.gif' class="img-fluid swal-logo mt-1 mb-0">
            `,
            allowOutsideClick: false,
            showConfirmButton: false
        });

    }else {

        Swal.close();

    }

}

export function toastrs({type = "success", options = null, code = null, title = null, subtitle = null}) {

    let toastrOptions = {};

    if(!title) {

        switch(type) {
            case "error":
                title = "¡Ups! Algo salió mal";
                break;

            case "success":
                title = "Exitoso";
                break;

            case "warning":
                title = "Atención";
                break;
        }

    }

    if(!options) {

        toastrOptions = {
            closeButton: true,
            closeHtml: '<button type="button" aria-label="Cerrar aviso">&times;</button>',
            progressBar: true,
            positionClass: "toast-top-right",
            showMethod: "slideDown",
            timeOut: 2000
        };

    }

    toastr.options = toastrOptions;
    toastr[type](subtitle ?? "", title ?? "");

}

/**
 * Controla los tooltips de Bootstrap 5 (misma API que inicializa `main.js` con `bootstrap.Tooltip`).
 *
 * @param {Object} options
 * @param {boolean} [options.show=true] — `false`: oculta todos los tooltips abiertos (instancias siguen vivas); `true`: destruye y vuelve a crear instancias en el DOM actual.
 * @param {number} [options.time] — Retraso en ms (0 = inmediato). Si se omite: `10` con `show: true`, `0` con `show: false`.
 * @param {string} [options.selector='[data-bs-toggle="tooltip"]'] — Selectores de disparadores.
 */
export function tooltips(options = {}) {

    const {show = true, selector = "[data-bs-toggle=\"tooltip\"]"} = options;
    const time = options.time !== undefined ? options.time : (show ? 10 : 0);

    const run = () => {

        const Bootstrap = window.bootstrap;

        if(!Bootstrap?.Tooltip) {

            return;

        }

        const triggers = document.querySelectorAll(selector);

        if(show) {

            triggers.forEach((el) => {

                const existing = Bootstrap.Tooltip.getInstance(el);

                if(existing) {

                    existing.dispose();

                }

                new Bootstrap.Tooltip(el);

            });

        }else {

            triggers.forEach((el) => {

                const existing = Bootstrap.Tooltip.getInstance(el);

                if(existing) {

                    existing.hide();

                }

            });

        }

    };

    time > 0 ? setTimeout(run, time) : run();

}

export function generateAlert({type = "warning", headerTitle = null, msgContent = null, width = 550}) {

    Swal.fire({title             : headerTitle,
               icon              : type,
               allowOutsideClick : false,
               allowEscapeKey    : false,
               html              : msgContent ?? "",
               width             : width,
               confirmButtonText: "Entendido",
               customClass: {
                   confirmButton: "btn btn-primary waves-effect"
               }});

}
