// Lightweight JSON viewer registered as an Alpine.js component.
//
// Tries to parse the supplied raw string as JSON. When it succeeds the
// component exposes the parsed value plus expand/copy helpers. When it
// fails, `parsed` stays null and the consuming template can fall back to
// rendering the raw text.
document.addEventListener('alpine:init', () => {
    if (typeof window.Alpine === 'undefined') {
        return;
    }

    window.Alpine.data('jsonViewer', (raw) => ({
        expanded: {},
        parsed: null,
        raw: raw,

        init() {
            try {
                this.parsed = JSON.parse(raw);
            } catch (e) {
                this.parsed = null;
            }
        },

        toggle(path) {
            this.expanded[path] = !this.expanded[path];
        },

        isCollapsed(path) {
            return !this.expanded[path];
        },

        copy(value) {
            const text = typeof value === 'string'
                ? value
                : JSON.stringify(value, null, 2);
            navigator.clipboard.writeText(text);
        },

        copyPath(path) {
            navigator.clipboard.writeText(path);
        },

        pretty() {
            if (this.parsed === null) {
                return this.raw;
            }
            try {
                return JSON.stringify(this.parsed, null, 2);
            } catch (e) {
                return this.raw;
            }
        },
    }));
});
