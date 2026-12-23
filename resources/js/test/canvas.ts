/**
 * jsdom has no canvas and gives every element a size of zero. With this,
 * Leaflet runs in tests. It draws nothing, but knows which shapes it has.
 */
export function pretendToDraw(): void {
    const context = new Proxy(
        {},
        { get: () => () => undefined, set: () => true },
    );

    HTMLCanvasElement.prototype.getContext = (() =>
        context) as unknown as typeof HTMLCanvasElement.prototype.getContext;

    for (const side of ['clientWidth', 'clientHeight'] as const) {
        Object.defineProperty(HTMLElement.prototype, side, {
            configurable: true,
            get: () => 512,
        });
    }

    globalThis.ResizeObserver ??= class {
        observe(): void {}
        unobserve(): void {}
        disconnect(): void {}
    };

    globalThis.matchMedia ??= ((query: string) => ({
        matches: query.includes('reduced-motion'),
        media: query,
        addEventListener: () => undefined,
        removeEventListener: () => undefined,
    })) as unknown as typeof matchMedia;
}
