/**
 * Administration → System follows an update live: it asks the updater's state
 * every few seconds while one runs (and now and then otherwise), keeps asking
 * through the maintenance of the switch (503/502 just mean "wait"), and
 * reloads onto the new release when the update has finished.
 */
function systemWatch({ url, running, finishedAt, serverFinishedAt }) {
    return {
        live: running,
        maintenance: false,
        status: null,
        message: null,
        log: [],
        timer: null,
        lastFinished: finishedAt,
        lastServerFinished: serverFinishedAt,

        init() {
            this.schedule();
            window.addEventListener('system-update-started', () => {
                this.live = true;
                this.schedule(1500);
            });
        },

        destroy() {
            clearTimeout(this.timer);
        },

        schedule(delay = null) {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.tick(), delay ?? (this.live ? 3000 : 30000));
        },

        async tick() {
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
                const json = response.ok && (response.headers.get('content-type') ?? '').includes('json') ? await response.json() : null;

                if (!json) {
                    // Maintenance (503), a release switching (502), a login page: wait.
                    this.maintenance = this.live;
                } else {
                    this.maintenance = false;
                    // Studio's update first; the server's packages when only they are on the move.
                    const server = json.server ?? {};
                    const studioRunning = json.status === 'running';
                    const serverRunning = server.status === 'running';
                    const shown = studioRunning || !serverRunning ? json : server;
                    this.status = shown.status;
                    this.message = shown.message;
                    this.log = shown.log ?? [];

                    const finished = (json.finished_at && json.finished_at !== this.lastFinished)
                        || (server.finished_at && server.finished_at !== this.lastServerFinished);
                    this.lastFinished = json.finished_at ?? this.lastFinished;
                    this.lastServerFinished = server.finished_at ?? this.lastServerFinished;

                    if (studioRunning || serverRunning) {
                        this.live = true;
                    } else if (this.live && finished) {
                        // Done (or rolled back): show what serves now.
                        setTimeout(() => window.location.reload(), 1200);
                        return;
                    } else if (finished) {
                        // Something finished on its own (the nightly run): draw the page again.
                        this.$wire.$refresh();
                    }
                }
            } catch {
                this.maintenance = this.live;
            }
            this.schedule();
        },
    };
}

/**
 * The same page's Domain section follows a move of the domain or of the dashboard's address,
 * or a new certificate (root's studio-domain, as its own unit): Caddy and Studio restart under
 * it, and after a move this very address is no longer Studio's. It asks the same status until
 * the task ends, then draws the page again; while nothing answers as Studio it counts, and the
 * page says where Studio went.
 */
function domainWatch({ url, running, finishedAt, log }) {
    return {
        running,
        away: 0,
        domainLog: log ?? [],
        domainTimer: null,
        lastDomainFinished: finishedAt,

        init() {
            if (this.running) {
                this.follow(2000);
            }
            window.addEventListener('domain-task-started', () => {
                this.running = true;
                this.away = 0;
                this.domainLog = [];
                this.follow(1500);
            });
        },

        destroy() {
            clearTimeout(this.domainTimer);
        },

        follow(delay = 3000) {
            clearTimeout(this.domainTimer);
            this.domainTimer = setTimeout(() => this.ask(), delay);
        },

        async ask() {
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
                const json = response.ok && (response.headers.get('content-type') ?? '').includes('json') ? await response.json() : null;
                const domain = json?.domain;

                if (!domain) {
                    // Maintenance, Caddy restarting, or an address that is no longer Studio's.
                    this.away++;
                } else {
                    this.away = 0;
                    this.domainLog = domain.log ?? this.domainLog;

                    if (domain.status !== 'running' && domain.finished_at !== this.lastDomainFinished) {
                        // Done, or put back: show where Studio is now.
                        setTimeout(() => window.location.reload(), 800);
                        return;
                    }
                }
            } catch {
                this.away++;
            }
            this.follow();
        },
    };
}

const register = () => {
    window.Alpine.data('systemWatch', systemWatch);
    window.Alpine.data('domainWatch', domainWatch);
};

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
