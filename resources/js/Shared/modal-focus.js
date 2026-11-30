const focusReturns = new WeakMap();

function canFocus(element) {
    return Boolean(element?.isConnected
        && element !== element.ownerDocument?.body
        && !element.disabled
        && element.getAttribute("aria-disabled") !== "true"
        && !element.closest("[hidden], [inert]")
        && element.getClientRects().length);
}

/** Remove listeners and temporary tabindex when a modal's page is unmounted. */
export function clearModalFocusReturn(modal) {
    if(modal) focusReturns.get(modal)?.();
}

/** Bootstrap restores data-api triggers itself; programmatic dialogs need the same return path. */
export function showModalWithFocusReturn(modal, {bootstrap = globalThis.window?.bootstrap, modalOptions} = {}) {
    if(!modal?.ownerDocument || !bootstrap?.Modal) return;
    clearModalFocusReturn(modal);

    const document = modal.ownerDocument;
    const trigger = modal.contains(document.activeElement) ? null : document.activeElement;
    let title = null;
    let previousTabindex = null;

    const cleanup = () => {
        modal.removeEventListener("hidden.bs.modal", restore);
        if(title) {
            title.removeEventListener("blur", cleanup);
            if(previousTabindex === null) title.removeAttribute("tabindex");
            else title.setAttribute("tabindex", previousTabindex);
        }
        focusReturns.delete(modal);
    };

    const restore = () => {
        modal.removeEventListener("hidden.bs.modal", restore);
        const activeDialog = document.activeElement?.closest('[aria-modal="true"]');
        const anotherModal = [...document.querySelectorAll('.modal.show, dialog[open], [aria-modal="true"]')]
            .some(element => element !== modal && !element.inert && element.getClientRects().length);
        if(anotherModal || (activeDialog && activeDialog !== modal)) {
            cleanup();
            return;
        }

        const headerAction = [...document.querySelectorAll(".fg-page-header__actions button, .fg-page-header__actions a[href]")]
            .find(canFocus);
        const target = canFocus(trigger) ? trigger : headerAction;
        if(target) {
            target.focus({preventScroll: true});
            cleanup();
            return;
        }

        title = document.querySelector(".fg-page-header h1, .fg-page-header h2");
        if(!canFocus(title)) {
            cleanup();
            return;
        }
        previousTabindex = title.getAttribute("tabindex");
        title.setAttribute("tabindex", "-1");
        title.addEventListener("blur", cleanup, {once: true});
        title.focus({preventScroll: true});
    };

    focusReturns.set(modal, cleanup);
    modal.addEventListener("hidden.bs.modal", restore, {once: true});
    bootstrap.Modal.getOrCreateInstance(modal, modalOptions).show();
}
