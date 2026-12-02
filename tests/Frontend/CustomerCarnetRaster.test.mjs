import assert from "node:assert/strict";
import test from "node:test";
import {repaintCarnetQr} from "../../resources/js/System/Components/Customers/customerCarnetCapture.js";

function fixture({width = 1200, height = 1600, drawError} = {}) {
    const events = [], stack = [];
    const context = {
        fillStyle: "original", imageSmoothingEnabled: true, transform: [3, 0, 0, 3, 30000, 0], globalAlpha: .35, globalCompositeOperation: "multiply",
        save() {stack.push({fillStyle: this.fillStyle, imageSmoothingEnabled: this.imageSmoothingEnabled, transform: [...this.transform], globalAlpha: this.globalAlpha, globalCompositeOperation: this.globalCompositeOperation}); events.push({type: "save"});},
        restore() {Object.assign(this, stack.pop()); events.push({type: "restore"});},
        setTransform(...matrix) {this.transform = matrix; events.push({type: "transform", matrix});},
        fillRect(...bounds) {events.push({type: "fill", color: this.fillStyle, bounds, transform: [...this.transform], alpha: this.globalAlpha, composite: this.globalCompositeOperation});},
        drawImage(image, ...bounds) {
            events.push({type: "draw", image, bounds, smoothing: this.imageSmoothingEnabled, transform: [...this.transform], alpha: this.globalAlpha, composite: this.globalCompositeOperation});
            if(drawError) throw drawError;
        }
    };
    const canvas = {width, height, getContext(type) {assert.equal(type, "2d"); return context;}};
    return {canvas, context, events};
}

test("el QR denso de 121 módulos se centra en 847 px con 7 px por módulo dentro de 864 px", () => {
    const {canvas, context, events} = fixture();
    const image = {naturalWidth: 968, naturalHeight: 968};
    const destination = repaintCarnetQr(canvas, image, {left: 168, top: 240, width: 864, height: 864, totalModules: 121});
    assert.deepEqual(destination, {left: 177, top: 249, width: 847, height: 847, pixelsPerModule: 7, totalModules: 121});
    assert.deepEqual(events.find(event => event.type === "fill"), {type: "fill", color: "#ffffff", bounds: [168, 240, 864, 864], transform: [1, 0, 0, 1, 0, 0], alpha: 1, composite: "source-over"});
    assert.deepEqual(events.find(event => event.type === "draw"), {type: "draw", image, bounds: [177, 249, 847, 847], smoothing: false, transform: [1, 0, 0, 1, 0, 0], alpha: 1, composite: "source-over"});
    assert.deepEqual(events.map(event => event.type), ["save", "transform", "fill", "draw", "restore"]);
    assert.equal(context.fillStyle, "original");
    assert.equal(context.imageSmoothingEnabled, true);
    assert.deepEqual(context.transform, [3, 0, 0, 3, 30000, 0]);
    assert.equal(context.globalAlpha, .35);
    assert.equal(context.globalCompositeOperation, "multiply");
    assert.equal(events.at(-1).type, "restore");
});

test("el QR corto conserva módulos enteros y el blanco del rectángulo anterior", () => {
    const {canvas, events} = fixture();
    const destination = repaintCarnetQr(canvas, {width: 980, height: 980}, {left: 168, top: 240, width: 864, height: 864, totalModules: 49});
    assert.deepEqual(destination, {left: 184, top: 256, width: 833, height: 833, pixelsPerModule: 17, totalModules: 49});
    assert.equal(events.find(event => event.type === "fill").color, "#ffffff");
    assert.equal(events.find(event => event.type === "draw").smoothing, false);
});

test("los límites fraccionarios se limpian por fuera y el QR se dibuja en coordenadas enteras", () => {
    const {canvas, events} = fixture();
    const destination = repaintCarnetQr(canvas, {naturalWidth: 580, naturalHeight: 580}, {left: 10.25, top: 20.75, width: 202.75, height: 205.5, totalModules: 29});
    assert.deepEqual(destination, {left: 25, top: 37, width: 174, height: 174, pixelsPerModule: 6, totalModules: 29});
    assert.deepEqual(events.find(event => event.type === "fill").bounds, [10, 20, 203, 207]);
});

test("se rechazan geometrías fuera del canvas o no finitas antes de modificarlo", () => {
    for(const bounds of [
        {left: -1}, {top: -1}, {width: 0}, {height: -1}, {width: Infinity}, {top: NaN},
        {left: 1190}, {top: 1590}, {left: "1"}
    ]) {
        const {canvas, events} = fixture();
        assert.throws(() => repaintCarnetQr(canvas, {width: 980, height: 980}, {left: 168, top: 240, width: 864, height: 864, totalModules: 49, ...bounds}), /invalid_qr_bounds/);
        assert.deepEqual(events, []);
    }
});

test("sólo se admiten módulos QR completos con cuatro módulos blancos por lado", () => {
    for(const totalModules of [0, 21, 28, 30, 49.5, 186, 189]) {
        const {canvas, events} = fixture();
        assert.throws(() => repaintCarnetQr(canvas, {width: 980, height: 980}, {left: 168, top: 240, width: 864, height: 864, totalModules}), /invalid_qr_modules/);
        assert.deepEqual(events, []);
    }
});

test("el origen debe ser cuadrado y estar compuesto por píxeles enteros por módulo", () => {
    for(const image of [null, {naturalWidth: 0, naturalHeight: 0, width: 980, height: 980}, {width: 981, height: 981}, {width: 980, height: 900}, {width: 24, height: 24}]) {
        const {canvas, events} = fixture();
        assert.throws(() => repaintCarnetQr(canvas, image, {left: 168, top: 240, width: 864, height: 864, totalModules: 49}), /invalid_qr_source/);
        assert.deepEqual(events, []);
    }
});

test("un destino diminuto, un canvas inválido o un contexto ausente no producen una imagen falsa", () => {
    const image = {width: 980, height: 980};
    const bounds = {left: 0, top: 0, width: 48, height: 48, totalModules: 49};
    assert.throws(() => repaintCarnetQr(fixture().canvas, image, bounds), /qr_raster_too_small/);
    for(const canvas of [null, {width: 0, height: 100}, {width: 100, height: 100, getContext: () => null}, {width: 100, height: 100, getContext: () => ({save() {}, restore() {}, fillRect() {}, drawImage() {}})}]) {
        assert.throws(() => repaintCarnetQr(canvas, image, {...bounds, width: 98, height: 98}), /invalid_carnet_canvas|carnet_context_unavailable/);
    }
});

test("un fallo de drawImage restaura las propiedades del contexto y propaga el error", () => {
    const failure = new Error("image unavailable");
    const {canvas, context, events} = fixture({drawError: failure});
    assert.throws(() => repaintCarnetQr(canvas, {width: 980, height: 980}, {left: 168, top: 240, width: 864, height: 864, totalModules: 49}), error => error === failure);
    assert.equal(context.fillStyle, "original");
    assert.equal(context.imageSmoothingEnabled, true);
    assert.deepEqual(context.transform, [3, 0, 0, 3, 30000, 0]);
    assert.equal(context.globalAlpha, .35);
    assert.equal(context.globalCompositeOperation, "multiply");
    assert.equal(events.at(-1).type, "restore");
});
