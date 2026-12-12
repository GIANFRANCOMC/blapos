const PREFERENCES_UPDATED_EVENT = "br:preferences-updated";
const EXCLUDED_FAVORITE_ROUTES = new Set(["home.index", "favorites.index"]);
const SVG_NAMESPACE = "http://www.w3.org/2000/svg";
const DEFAULT_SUBMODULE_ICON = "fa-regular fa-file";

export function getNavigationIconHref(id, kind = "submodule") {
    const symbol = document.getElementById(`fg-${kind}-icon-${id}`);
    return symbol ? `#${symbol.id}` : null;
}

export function getNavigationFallbackIcon(icon, kind = "submodule") {
    if(typeof icon === "string" && /^fa-[a-z0-9-]+(?: fa-[a-z0-9-]+)+$/.test(icon)) return icon;

    return kind === "world" ? "fa-solid fa-folder" : DEFAULT_SUBMODULE_ICON;
}

export function canFavoritePage(page) {
    return !EXCLUDED_FAVORITE_ROUTES.has(page?.dom_route);
}

export function getFavoriteGroups(sections, preferences) {
    const favoriteIds = new Set(
        (preferences?.config_companies_sub_sections?.sub_sections || [])
            .filter(preference => preference?.is_favorite)
            .map(preference => Number(preference.sub_section_id))
    );

    return (sections || []).map(section => {
        const items = (section?.sub_sections || section?.subSections || [])
            .filter(page => canFavoritePage(page) && favoriteIds.has(Number(page.id)))
            .map(page => ({
                id: page.id,
                label: page.dom_label,
                url: page.dom_route_url,
                icon: page.dom_icon || DEFAULT_SUBMODULE_ICON,
            }));

        return {section: section?.dom_label, items};
    }).filter(group => group.items.length > 0);
}

export function initializeMenu() {
    const closeMobilePanel = initializeWorldNavigation();
    initializeNavbarSearch(closeMobilePanel);
    initializeFavorites();

    document.querySelector(".fg-user-logout")?.addEventListener("click", confirmLogout);

}

export function navbarItem(id, {type = "active", addClass = null} = {}) {
    if(!id) return;

    for(const item of document.getElementsByClassName(id)) {
        item.classList.add(type);
    }

    const item = document.getElementById(id);
    item?.classList.add(type);
    if(addClass) item?.classList.add(addClass);
}

export function updateMenuPreferences(preferences) {
    window.preferences = preferences;
    window.dispatchEvent(new CustomEvent(PREFERENCES_UPDATED_EVENT, {detail: {preferences}}));
}

function initializeWorldNavigation() {

    const navigation = document.getElementById("fg-layout-menu");
    const layout = navigation?.closest(".fg-layout");

    if(!layout) {

        return;

    }

    const desktopTrigger = navigation.querySelector('[data-fg-menu-toggle="desktop"]');
    const mobileTrigger = layout.querySelector('[data-fg-menu-toggle="mobile"]');
    const mobileFocusTarget = mobileTrigger || layout.querySelector("#brNavbarSearchInput");
    const modules = Array.from(navigation.querySelectorAll(".fg-world[data-navigation-section]"));
    const context = navigation.querySelector(".fg-context");
    const panels = Array.from(navigation.querySelectorAll("[data-navigation-panel]"));
    const content = layout.querySelector(".fg-layout-content");
    const backdrop = layout.querySelector("[data-fg-menu-close]");
    const mobile = window.matchMedia("(max-width: 767px)");
    const currentSectionId = document.documentElement.dataset.navigationSectionId || "";
    const currentPanel = panels.find(panel => panel.dataset.navigationPanel === currentSectionId);
    const initialPanel = panels.find(panel => !panel.hidden);
    let renderedPanel = initialPanel || currentPanel;
    let panelOpener = null;

    const triggers = [desktopTrigger, mobileTrigger];

    function setVisiblePanel(selectedPanel, {animate = true, returnFocus = false, drawerOpen = mobile.matches && Boolean(mobileTrigger && selectedPanel)} = {}) {
        const hasSubmenu = Boolean(selectedPanel);
        const wasContextOpen = !context.inert;
        const selectedSectionId = selectedPanel?.dataset.navigationPanel || currentSectionId;
        // Keep the outgoing panel mounted while the drawer slides out.
        if(hasSubmenu || drawerOpen) renderedPanel = selectedPanel;
        document.documentElement.classList.toggle("fg-menu-motion", animate);
        if(content) content.inert = drawerOpen;
        const closingFocusedNavigation = mobile.matches && !drawerOpen && navigation.contains(document.activeElement);
        if(!hasSubmenu && (returnFocus || closingFocusedNavigation || context.contains(document.activeElement))) {
            const focusTarget = mobile.matches ? mobileFocusTarget : panelOpener || desktopTrigger;
            focusTarget?.focus({preventScroll: true});
        }

        modules.forEach(function (moduleButton) {
            const selected = moduleButton.dataset.navigationSection === selectedSectionId;
            moduleButton.classList.remove("active", "open");
            moduleButton.classList.toggle("is-active", selected);
            if(moduleButton.tagName === "BUTTON") {
                moduleButton.setAttribute("aria-expanded", String(selected && hasSubmenu));
            }
        });

        panels.forEach(function (panel) {
            const visible = panel === renderedPanel;
            if(!visible || !hasSubmenu) panel.classList.remove("is-entering");
            if(visible && panel.hidden && wasContextOpen) panel.classList.add("is-entering");
            panel.hidden = !visible;
        });

        context.inert = !hasSubmenu;
        context.setAttribute("aria-hidden", String(!hasSubmenu));
        navigation.classList.toggle("without-context", !hasSubmenu);
        navigation.classList.toggle("has-context", hasSubmenu);
        navigation.classList.toggle("fg-navigation--open", drawerOpen);
        navigation.inert = mobile.matches && !drawerOpen;
        if(desktopTrigger) {
            const label = `${hasSubmenu ? "Ocultar" : "Mostrar"} submódulos`;
            desktopTrigger.disabled = !hasSubmenu && !currentPanel;
            desktopTrigger.setAttribute("aria-expanded", String(hasSubmenu));
            desktopTrigger.setAttribute("aria-label", label);
            desktopTrigger.title = label;
        }
        if(mobileTrigger) {
            mobileTrigger.disabled = modules.length === 0;
            mobileTrigger.setAttribute("aria-expanded", String(drawerOpen));
            mobileTrigger.setAttribute("aria-label", `${drawerOpen ? "Ocultar" : "Mostrar"} menú lateral`);
        }
        return revealCurrentPage(selectedPanel);
    }

    function revealCurrentPage(panel) {
        if(panel !== currentPanel) return;

        const page = panel?.querySelector('.fg-context__page[aria-current="page"]');
        page?.scrollIntoView({block: "nearest", inline: "nearest", behavior: "instant"});
        return page;
    }

    function openPanel(panel, opener, moveFocus) {
        panelOpener = opener;
        const moveFocusFromPanel = !context.inert && renderedPanel !== panel && context.contains(document.activeElement);
        if(moveFocusFromPanel && opener) opener.focus({preventScroll: true});
        const currentPage = setVisiblePanel(panel);
        if(moveFocus || moveFocusFromPanel) {
            (currentPage || panel.querySelector(".fg-context__page"))?.focus({preventScroll: Boolean(currentPage)});
        }
    }

    function isNavigationOpen() {
        return mobile.matches ? navigation.classList.contains("fg-navigation--open") : !context.inert;
    }

    function closePanel(returnFocus = true) {
        if(!isNavigationOpen()) return;

        setVisiblePanel(null, {returnFocus});
    }

    setVisiblePanel(mobile.matches ? null : initialPanel, {animate: false});
    mobile.addEventListener("change", () => {
        const previousTrigger = mobile.matches ? desktopTrigger : mobileTrigger;
        const focusedElement = document.activeElement;
        const hadTriggerFocus = previousTrigger && focusedElement === previousTrigger;
        const hadContextFocus = context.contains(focusedElement);
        const nextPanel = mobile.matches || context.inert ? null : currentPanel;
        const currentPage = setVisiblePanel(nextPanel, {animate: false});
        if(hadContextFocus && nextPanel) {
            (currentPage || nextPanel.querySelector(".fg-context__page") || desktopTrigger)?.focus({preventScroll: true});
        } else if(hadTriggerFocus && document.activeElement === previousTrigger) {
            const nextTrigger = mobile.matches ? mobileFocusTarget : desktopTrigger;
            (nextTrigger?.disabled ? modules[0] : nextTrigger)?.focus({preventScroll: true});
        }
    });

    function togglePanel() {
        if(isNavigationOpen()) {
            closePanel(false);
        } else if(mobile.matches) {
            setVisiblePanel(currentPanel, {drawerOpen: true});
            (modules.find(button => button.classList.contains("is-active")) || currentPanel?.querySelector(".fg-context__page") || modules[0])
                ?.focus({preventScroll: true});
        } else if(currentPanel) {
            openPanel(currentPanel, desktopTrigger, true);
        }
    }

    triggers.forEach(trigger => trigger?.addEventListener("click", togglePanel));

    modules.forEach(function (moduleButton) {

        moduleButton.addEventListener("click", event => {
            if(moduleButton.tagName === "A") return;

            const panel = panels.find(candidate => candidate.dataset.navigationPanel === moduleButton.dataset.navigationSection);
            if(panel) openPanel(panel, moduleButton, mobile.matches || event.detail === 0);
        });

    });

    backdrop?.addEventListener("click", () => closePanel());

    document.addEventListener("click", event => {
        if(!isNavigationOpen() || navigation.contains(event.target) || mobileTrigger?.contains(event.target)) return;
        if(mobile.matches || !currentPanel) closePanel(false);
        else if(renderedPanel !== currentPanel) openPanel(currentPanel, null, false);
    });

    document.addEventListener("keydown", event => {
        if(event.defaultPrevented || !isNavigationOpen()) return;
        const fromMenu = navigation.contains(event.target) || mobileTrigger?.contains(event.target);
        if(event.key === "Escape" && (fromMenu || mobile.matches)) {
            event.preventDefault();
            closePanel();
        }
    });

    const closeMobilePanel = () => {
        if(mobile.matches) closePanel();
    };

    function sectionIdFor(target) {

        const directSection = target.closest("[data-navigation-section]")?.dataset.navigationSection;

        if(directSection) {

            return directSection;

        }

        const targetTokens = Array.from(target.classList);
        const matchingModule = modules
            .find(function (moduleLink) {

                return targetTokens.some(function (token) {

                    return token.startsWith("menu-parent-") && moduleLink.classList.contains(token);

                });

            });

        return matchingModule?.dataset.navigationSection || null;

    }

    if(document.documentElement.dataset.navigationPage) return closeMobilePanel;

    const activeObserver = new MutationObserver(function (mutations) {

        mutations.forEach(function (mutation) {

            if(!context.inert && renderedPanel !== currentPanel) return;

            const target = mutation.target;

            if(!target.classList.contains("active") && !target.classList.contains("open")) {

                return;

            }

            const sectionId = sectionIdFor(target);

            if(!sectionId) {

                return;

            }

            modules.forEach(function (moduleLink) {

                const isActive = moduleLink.dataset.navigationSection === sectionId;
                moduleLink.classList.toggle("is-active", isActive);

            });

        });

    });

    navigation.querySelectorAll("[class*='menu-']").forEach(function (element) {

        activeObserver.observe(element, {
            attributes: true,
            attributeFilter: ["class"]
        });

    });

    return closeMobilePanel;

}

const normalizeSearchText = value => String(value ?? "")
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLocaleLowerCase("es")
    .trim();

export function rankNavigationItems(items, query, limit = items.length) {

    const search = normalizeSearchText(query);

    if(!search) {
        const current = items.find(item => item.isCurrent);
        const ordered = current ? [current, ...items.filter(item => item !== current)] : items;
        return ordered.slice(0, limit);
    }

    const terms = search.split(/\s+/);

    return items
        .map((item, index) => {

            const label = normalizeSearchText(item.label);
            const world = normalizeSearchText(item.world);
            const group = normalizeSearchText(item.group);
            const description = normalizeSearchText(item.description);
            const combined = `${label} ${world} ${group} ${description}`;

            if(!terms.every(term => combined.includes(term))) return null;

            const score = label === search ? 100
                : label.startsWith(search) ? 80
                : label.includes(search) ? 60
                : world.includes(search) ? 30
                : group.includes(search) ? 20
                : 10;

            return {item, index, score};

        })
        .filter(Boolean)
        .sort((left, right) => (right.score - left.score) || (left.index - right.index))
        .slice(0, limit)
        .map(result => result.item);

}

function initializeNavbarSearch(closeMobilePanel) {

    const root = document.getElementById("brNavbarSearch");

    if(!root) return;

    const input = root.querySelector("#brNavbarSearchInput");
    const compact = window.matchMedia("(max-width: 480px)");
    const defaultPlaceholder = input.placeholder;
    const updatePlaceholder = () => {
        input.placeholder = compact.matches ? input.dataset.compactPlaceholder : defaultPlaceholder;
    };
    updatePlaceholder();
    compact.addEventListener("change", updatePlaceholder);

    const panel = root.querySelector("#brNavbarSearchPanel");
    const results = root.querySelector("#brNavbarSearchResults");
    const empty = root.querySelector("#brNavbarSearchEmpty");
    const status = root.querySelector("#brNavbarSearchStatus");
    const items = Array.from(root.querySelectorAll("[data-fg-search-item]"))
        .map(element => ({
            element,
            label: element.dataset.searchLabel,
            world: element.dataset.searchWorld,
            group: element.dataset.searchGroup,
            description: element.dataset.searchDescription,
            isCurrent: element.getAttribute("aria-current") === "page",
        }));
    let visible = [];

    function setPrimary(item) {

        items.forEach(candidate => {
            candidate.element.classList.toggle("is-primary-result", candidate === item);
        });

    }

    function render() {

        visible = rankNavigationItems(items, input.value);
        const shown = new Set(visible.map(item => item.element));

        items.forEach(item => {
            item.element.hidden = !shown.has(item.element);
        });

        visible.forEach(item => results.appendChild(item.element));
        setPrimary(visible[0]);

        empty.textContent = items.length === 0
            ? "No tienes módulos disponibles para buscar."
            : "No se encontraron módulos con ese término.";
        empty.hidden = visible.length > 0;
        status.textContent = visible.length === 0 ? empty.textContent
            : visible.length === 1 ? "1 módulo disponible."
            : `${visible.length} módulos disponibles.`;

    }

    function open() {

        render();
        panel.hidden = false;
        results.scrollTop = 0;

    }

    function close() {

        panel.hidden = true;
        status.textContent = "";

    }

    input.addEventListener("focus", () => { if(panel.hidden) open(); });
    input.addEventListener("input", open);
    input.addEventListener("click", () => { if(panel.hidden) open(); });
    input.addEventListener("keydown", event => {

        if(event.key === "ArrowDown" || event.key === "ArrowUp") {

            event.preventDefault();
            if(panel.hidden) open();
            const target = event.key === "ArrowDown" ? visible[0] : visible.at(-1);
            target?.element.focus();

        }else if(event.key === "Enter" && !panel.hidden && visible.length > 0) {

            event.preventDefault();
            visible[0].element.click();

        }

    });

    panel.addEventListener("keydown", event => {

        if(event.key !== "ArrowDown" && event.key !== "ArrowUp") return;

        event.preventDefault();
        const index = visible.findIndex(item => item.element === document.activeElement);
        const next = index + (event.key === "ArrowDown" ? 1 : -1);

        if(next < 0) input.focus({preventScroll: true});
        else visible[Math.min(next, visible.length - 1)]?.element.focus();

    });

    panel.addEventListener("focusin", event => {
        setPrimary(visible.find(item => item.element === event.target));
    });

    root.addEventListener("keydown", event => {
        if(event.key !== "Escape" || panel.hidden) return;
        event.preventDefault();
        input.focus({preventScroll: true});
        close();
    });

    document.addEventListener("keydown", event => {

        if(!(event.ctrlKey || event.metaKey) || event.altKey || event.key.toLowerCase() !== "k") return;

        event.preventDefault();
        closeMobilePanel?.();
        input.focus({preventScroll: true});
        input.select();
        if(panel.hidden) open();

    });

    document.addEventListener("pointerdown", event => {
        if(!root.contains(event.target)) close();
    });

    document.addEventListener("focusin", event => {
        if(!root.contains(event.target)) close();
    });

}
function initializeFavorites() {
    const root = document.getElementById("brFabFavorites");
    if (!root) return;
    const body = document.getElementById("brFabFavoritesBody");
    const count = document.getElementById("brFabFavoritesCount");
    const empty = document.getElementById("brFabFavoritesEmpty");
    function renderFavoriteItems(preferences) {
        const groups = getFavoriteGroups(window.sections, preferences);
        const totalItems = groups.reduce((total, group) => total + group.items.length, 0);
        count.textContent = String(totalItems);
        count.hidden = totalItems === 0;
        empty.hidden = totalItems > 0;
        body.replaceChildren();
        groups.forEach(group => {
            const section = document.createElement("section");
            section.className = "fg-topbar__favorite-group";
            const title = document.createElement("h3");
            title.className = "fg-topbar__group-label";
            title.textContent = group.section;
            section.append(title);
            group.items.forEach(item => {
                const link = document.createElement("a");
                link.className = "dropdown-item fg-menu__item";
                link.href = item.url;
                const iconSlot = document.createElement("span");
                iconSlot.className = "fg-topbar__module-icon";
                iconSlot.setAttribute("aria-hidden", "true");
                const href = getNavigationIconHref(item.id);
                if(href) {
                    const svg = document.createElementNS(SVG_NAMESPACE, "svg");
                    svg.classList.add("fg-submodule-icon");
                    svg.setAttribute("viewBox", "0 0 24 24");
                    svg.setAttribute("focusable", "false");
                    const use = document.createElementNS(SVG_NAMESPACE, "use");
                    use.setAttribute("href", href);
                    svg.append(use);
                    iconSlot.append(svg);
                } else {
                    const icon = document.createElement("i");
                    icon.className = getNavigationFallbackIcon(item.icon);
                    iconSlot.append(icon);
                }
                link.append(iconSlot, item.label);
                section.append(link);
            });
            body.append(section);
        });
    }
    window.addEventListener(PREFERENCES_UPDATED_EVENT, event => {
        renderFavoriteItems(event.detail?.preferences || window.preferences || {});
    });
}

function confirmLogout() {

    const submitLogout = function () {

        document.getElementById("logout")?.requestSubmit();

    };

    if (!window.Swal) {

        if (window.confirm("Cerrar sesión: tendrás que volver a ingresar tus credenciales.")) submitLogout();

        return;

    }

    window.Swal.fire({
        allowEscapeKey: false,
        title: "¿Cerrar sesión?",
        text: "Tendrás que volver a ingresar tus credenciales para continuar.",
        showCancelButton: true,
        showCloseButton: true,
        closeButtonAriaLabel: "Cerrar confirmación",
        confirmButtonText: "Cerrar sesión",
        buttonsStyling: false,
        customClass: {
            container: "fg-swal-layer",
            popup: "fg-swal",
            confirmButton: "fg-button fg-button--danger",
            cancelButton: "fg-button fg-button--secondary"
        },
        reverseButtons: true
    }).then(function (result) {

        if (result.isConfirmed) submitLogout();

    });

}
