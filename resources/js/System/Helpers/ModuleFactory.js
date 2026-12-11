/**
 * Factory para crear módulos CRUD fácilmente
 * Simplifica la creación de nuevos módulos con configuración mínima
 */

import * as Requests from "./Requests.js";
import * as Constants from "./Constants.js";
import * as Utils from "./Utils.js";

/**
 * Crea el estado inicial de un módulo CRUD.
 * @param {Object} config - Configuración {entity: string, menuId: string, pageTitle: string, pageTitleSingular: string}
 * @returns {Object} Estructura inicial del módulo
 */
export function initCrudModule(config = {}) {
    const entity = config.entity || "entity";
    const menuId = config.menuId || `menu-item-${entity}`;
    const pageTitle = config.pageTitle || "Entidad";
    const pageTitleSingular = config.pageTitleSingular || pageTitle;
    const modalTitle = pageTitleSingular.toLocaleLowerCase("es-PE");

    return {
        lists: {
            [entity]: {
                extras: {
                    loading: false,
                    route: Requests.config({entity, type: "list"})
                },
                filters: {
                    filter_by: null,
                    word: ""
                },
                appliedFilters: null,
                records: {
                    total: 0,
                    data: [],
                    current_page: 1,
                    last_page: 1,
                    links: []
                }
            }
        },
        forms: {
            [entity]: {
                createUpdate: {
                    extras: {
                        modals: {
                            default: {
                                id: Utils.uuid(),
                                titles: {
                                    store: `Agregar ${modalTitle}`,
                                    update: `Editar ${modalTitle}`
                                }
                            }
                        }
                    },
                    data: {},
                    errors: {}
                }
            }
        },
        options: {},
        config: {
            ...Constants.generalConfig,
            entity: {
                ...Requests.config({entity}),
                page: {
                    title: pageTitle,
                    active: true,
                    menu: {
                        id: menuId
                    }
                }
            }
        }
    };
}
