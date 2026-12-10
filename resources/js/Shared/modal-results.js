const SUSPENDED_CLASS = "fg-modal-result-hidden";
const suspendedCounts = new WeakMap();
const visibleOverlayStates = new WeakMap();

function isResult(options) {
    return ["success", "error"].includes(options.icon)
        && options.showConfirmButton !== false
        && !options.showCancelButton && !options.showDenyButton
        && !options.input && !options.preConfirm;
}

export function closeModal(element, instance) {
    return new Promise(resolve => {
        const finish = () => {
            element.removeEventListener("hidden.bs.modal", finish);
            resolve();
        };
        element.addEventListener("hidden.bs.modal", finish, {once: true});

        const hide = () => {
            instance.hide();
            // A module can explicitly prevent closing while another operation runs.
            if(instance._isShown && !instance._isTransitioning) finish();
        };

        if(instance._isTransitioning) {
            if(instance._isShown) element.addEventListener("shown.bs.modal", hide, {once: true});
        }else if(element.classList.contains("show")) {
            hide();
        }else {
            finish();
        }
    });
}

function restoreAttribute(element, name, value) {
    if(value === null) element.removeAttribute(name);
    else element.setAttribute(name, value);
}

function overlayFocusTarget(element, preferred) {
    const available = target => target?.isConnected && element.contains(target) && !target.disabled
        && target.getAttribute?.("aria-disabled") !== "true" && !target.closest?.("[hidden], [inert]")
        && (!target.getClientRects || target.getClientRects().length > 0);
    if(available(preferred)) return preferred;
    return [...(element.querySelectorAll?.("button, [href], input, select, textarea, [tabindex]") || [])]
        .find(target => target.tabIndex !== -1 && available(target)) || element;
}

/** An overlay can suspend interaction without closing the modal beneath it. */
function prepareVisibleOverlay({modals, instances, focus}) {
    focus?.blur?.();
    modals.forEach(element => {
        let state = visibleOverlayStates.get(element);
        if(!state) {
            const trap = instances.get(element)?._focustrap;
            state = {
                count: 0, trap, trapWasActive: trap?._isActive === true,
                inert: element.inert,
                inertAttribute: element.getAttribute("inert"),
                ariaHidden: element.getAttribute("aria-hidden"),
                ariaModal: element.getAttribute("aria-modal"),
                focus: element.contains(focus) ? focus : null
            };
            visibleOverlayStates.set(element, state);
            if(state.trapWasActive) trap.deactivate();
        }
        state.count++;
        element.inert = true;
        element.setAttribute("aria-hidden", "true");
        element.setAttribute("aria-modal", "false");
    });

    let restored = false;
    return {
        ready: Promise.resolve(),
        restore() {
            if(restored) return;
            restored = true;
            const available = [];
            modals.forEach(element => {
                const state = visibleOverlayStates.get(element);
                if(!state || --state.count > 0) return;
                visibleOverlayStates.delete(element);
                element.inert = state.inert;
                restoreAttribute(element, "inert", state.inertAttribute);
                restoreAttribute(element, "aria-hidden", state.ariaHidden);
                restoreAttribute(element, "aria-modal", state.ariaModal);
                if(element.isConnected !== false && element.classList.contains("show") && !element.inert && !suspendedCounts.has(element) && state.trapWasActive) {
                    available.push({element, state});
                }
            });
            const remaining = available.at(-1);
            if(!remaining) return;
            remaining.state.trap.activate();
            overlayFocusTarget(remaining.element, remaining.state.focus)?.focus?.({preventScroll: true});
        }
    };
}

/** One lifecycle for final results and accessible overlays above an existing modal. */
export function prepareModalResult({options, document, bootstrap}) {
    const Modal = bootstrap?.Modal;
    const validationLoader = options.formValidation === true && options.showConfirmButton === false
        && !options.showCancelButton && !options.showDenyButton && !options.input;
    const confirmation = options.showCancelButton === true || options.showDenyButton === true;
    if((!isResult(options) && !validationLoader && !confirmation) || !Modal || !document.querySelectorAll) return null;

    const modals = [...document.querySelectorAll(".modal")]
        .filter(element => element.classList.contains("show") || element.style.display === "block");
    if(options.formValidation === true) modals.push(...document.querySelectorAll(".platform-modal"));
    if(!modals.length) return null;

    const instances = new Map(modals.map(element => [element, Modal.getInstance(element)]));
    const focus = document.activeElement;
    if(confirmation || options.preserveModal === true || (options.formValidation === true && (options.icon === "error" || validationLoader))) {
        return prepareVisibleOverlay({modals, instances, focus});
    }
    const suspended = [...modals, ...document.querySelectorAll(".modal-backdrop")];
    suspended.forEach(element => {
        suspendedCounts.set(element, (suspendedCounts.get(element) || 0) + 1);
        element.classList.add(SUSPENDED_CLASS);
    });
    focus?.blur?.();

    const deactivate = () => instances.forEach(instance => instance?._focustrap?.deactivate());
    deactivate();

    const closing = [];
    if(options.icon === "success") {
        // The last non-inert modal is the active form. A stacked parent keeps its data.
        const active = modals.filter(element => !element.inert && element.classList.contains("show")).at(-1);
        modals.forEach(element => {
            const instance = instances.get(element);
            if(instance && (element === active || !element.classList.contains("show"))) {
                closing.push(closeModal(element, instance));
            }
        });
    }

    let restored = false;
    return {
        ready: Promise.all(closing).then(deactivate),
        restore() {
            if(restored) return;
            restored = true;
            suspended.forEach(element => {
                const count = (suspendedCounts.get(element) || 1) - 1;
                if(count) suspendedCounts.set(element, count);
                else {
                    suspendedCounts.delete(element);
                    element.classList.remove(SUSPENDED_CLASS);
                }
            });
            const remaining = modals.filter(element => element.classList.contains("show") && !element.inert).at(-1);
            if(!remaining || suspendedCounts.has(remaining) || visibleOverlayStates.has(remaining)) return;
            instances.get(remaining)?._focustrap?.activate();
            if(focus?.isConnected && remaining.contains(focus)) focus.focus({preventScroll: true});
        }
    };
}
