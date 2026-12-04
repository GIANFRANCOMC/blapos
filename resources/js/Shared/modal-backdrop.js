/** Style only the backdrop owned by this Bootstrap modal; Bootstrap keeps its lifecycle. */
export function markModalBackdrop(modal, className, {bootstrap = globalThis.window?.bootstrap} = {}) {
    const backdrop = modal && bootstrap?.Modal?.getInstance(modal)?._backdrop?._element;
    if(!backdrop?.isConnected || !backdrop.classList.contains("modal-backdrop")) return () => {};

    const alreadyMarked = backdrop.classList.contains(className);
    if(!alreadyMarked) backdrop.classList.add(className);
    let released = false;
    return () => {
        if(released) return;
        released = true;
        if(!alreadyMarked) backdrop.classList.remove(className);
    };
}
