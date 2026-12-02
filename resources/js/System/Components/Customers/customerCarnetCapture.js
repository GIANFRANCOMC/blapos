/** Keep the exported QR on whole pixels after the card has been rasterized. */
export function repaintCarnetQr(canvas, image, {left, top, width, height, totalModules} = {}) {
    if(!canvas || !Number.isInteger(canvas.width) || !Number.isInteger(canvas.height)
        || canvas.width < 1 || canvas.height < 1 || typeof canvas.getContext !== "function") {
        throw new Error("invalid_carnet_canvas");
    }
    if(![left, top, width, height].every(Number.isFinite) || left < 0 || top < 0 || width <= 0 || height <= 0
        || left + width > canvas.width || top + height > canvas.height) {
        throw new Error("invalid_qr_bounds");
    }
    // QR versions 1–40 have 21–177 modules, plus four blank modules on every side.
    if(!Number.isInteger(totalModules) || totalModules < 29 || totalModules > 185 || (totalModules - 29) % 4 !== 0) {
        throw new Error("invalid_qr_modules");
    }
    const sourceWidth = image?.naturalWidth ?? image?.width;
    const sourceHeight = image?.naturalHeight ?? image?.height;
    if(!Number.isInteger(sourceWidth) || sourceWidth < totalModules || sourceWidth !== sourceHeight || sourceWidth % totalModules !== 0) {
        throw new Error("invalid_qr_source");
    }
    const pixelsPerModule = Math.floor(Math.min(width, height) / totalModules);
    if(pixelsPerModule < 1) throw new Error("qr_raster_too_small");
    const side = totalModules * pixelsPerModule;
    const destination = {
        left: Math.round(left + (width - side) / 2),
        top: Math.round(top + (height - side) / 2),
        width: side,
        height: side,
        pixelsPerModule,
        totalModules
    };
    const context = canvas.getContext("2d");
    if(!context || !["save", "restore", "setTransform", "fillRect", "drawImage"].every(method => typeof context[method] === "function")) {
        throw new Error("carnet_context_unavailable");
    }
    context.save();
    try {
        // html2canvas leaves its viewport transform active; these bounds are already pixels.
        context.setTransform(1, 0, 0, 1, 0, 0);
        context.globalAlpha = 1;
        context.globalCompositeOperation = "source-over";
        context.fillStyle = "#ffffff";
        const clearLeft = Math.floor(left), clearTop = Math.floor(top);
        context.fillRect(clearLeft, clearTop, Math.ceil(left + width) - clearLeft, Math.ceil(top + height) - clearTop);
        context.imageSmoothingEnabled = false;
        context.drawImage(image, destination.left, destination.top, side, side);
    } finally {
        context.restore();
    }
    return destination;
}
