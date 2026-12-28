/**
 * The list of messages follows what is written while the person is at its end,
 * and stays where it is while they read further up. Opening a row is reading:
 * the list does not run to the end under their eyes.
 */
const NEAR = 96;

function chatScroll() {
    let box = null;
    let watcher = null;

    return {
        stick: true,
        /** The end is out of sight: the way back to it shows. */
        away: false,

        init() {
            box = this.$root;
            this.end();
            // the list is as tall as its content, or as the keyboard of a phone leaves it: both move the end
            watcher = new ResizeObserver(() => this.follow());
            watcher.observe(box);
            watcher.observe(this.$refs.list);
        },

        destroy() {
            watcher?.disconnect();
        },

        check() {
            this.stick = box.scrollHeight - box.scrollTop - box.clientHeight < NEAR;
            this.away = !this.stick;
        },

        follow() {
            if (this.stick) this.end();
            else this.check();
        },

        end() {
            box.scrollTop = box.scrollHeight;
        },

        jump() {
            this.stick = true;
            this.away = false;
            this.end();
        },

        /** A click that opens or closes a row: its place on the screen stays. */
        reading(event) {
            if (event.target.closest('button[aria-expanded], summary, [data-row-toggle]')) this.stick = false;
        },

        /** More of the past, above: what was on screen stays there. */
        async earlier() {
            const fromEnd = box.scrollHeight - box.scrollTop;
            this.stick = false;
            await this.$wire.showEarlier();
            await new Promise((drawn) => requestAnimationFrame(drawn));
            box.scrollTop = box.scrollHeight - fromEnd;
        },
    };
}

const register = () => window.Alpine.data('chatScroll', chatScroll);

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
