/* What is Studio? The main explainer (home page). */
boot({
  scenes: [
    { d: 5.4, draw(t) {
      brandMark(640, 240, 2.3, { p: P(t, .2, 1.1, E.lin) });
      heading('Meet studio.', 640, 430, t, 1.0, { size: 92 });
      text('your whole studio on one server: your AI agent does the work, your team decides', 640, 500, { font: F.hand(36), align: 'center', c: C.ink2, p: P(t, 1.9, 3.0, E.lin) });
      sparkle(470, 190, 1, { p: P(t, 1.4, 1.8) }); sparkle(820, 300, .8, { p: P(t, 1.6, 2.0) });
    } },
    { d: 8.2, draw(t) {
      person(640, 250, 1.05, { p: P(t, .1, .6), hair: 'short', shirt: C.lime, mood: t > 3 ? 'worried' : 'happy', sweat: t > 3.6 });
      const tools = [['git hosts', 200, 150], ['chat', 230, 300], ['passwords', 200, 450], ['servers', 1080, 150], ['preview links', 1060, 300], ['backups', 1080, 450], ['SQL client', 420, 560], ['SSH keys', 860, 560]];
      tools.forEach(([l, x, y], i) => chip(x, y, l, { p: P(t, .6 + i * .25, 1.0 + i * .25), align: 'center', size: 22, fill: i % 2 ? C.amberSoft : C.card }));
      for (let i = 0; i < 8; i++) { const [, x, y] = tools[i]; stroke(SH.line(x + (x < 640 ? 70 : -70), y, 640 + (x < 640 ? -60 : 60), 320), { dash: [6, 9], w: 2, c: C.muted, p: P(t, 2.6, 3.2) }); }
      caption('An agency’s day: a dozen tools, a dozen logins, one worried PM.', t, 1.0, 8.2, { hl: 'a dozen tools', size: 30 });
    } },
    { d: 9.0, draw(t) {
      person(150, 260, .95, { p: P(t, .1, .6), hair: 'bun', shirt: C.pink, mood: 'happy', hairC: C.skin3 });
      bubble(220, 80, 360, 96, { p: P(t, .6, 1.1), tail: [200, 200], text: ['Filter orders by date,', 'by Friday?'], size: 30 });
      robot(560, 330, .9, { p: P(t, 1.6, 2.1), talk: t > 2.2 && t < 5 });
      const steps = ['story', 'plan', 'code', 'tests', 'pull request'];
      steps.forEach((l, i) => { chip(760 + (i % 2) * 220, 140 + i * 72, l, { p: P(t, 2.4 + i * .45, 2.8 + i * .45), size: 22, fill: i === 4 ? C.lime : C.card, icon: 'check' }); });
      text('in each person’s own workspace, on a branch', 900, 540, { font: F.hand(30), align: 'center', c: C.ink2, p: P(t, 5.0, 5.8, E.lin) });
      caption('Plain words in, a pull request out, by your AI agent.', t, 1.0, 9.0, { hl: 'a pull request out', size: 31 });
    } },
    { d: 8.6, draw(t) {
      card(100, 130, 480, 260, { p: P(t, .1, .6), title: 'The agent asks', sub: 'php artisan migrate:fresh --seed', lines: 2 });
      const b = [['Allow', C.limeSoft], ['Always allow', C.card], ['Deny', C.redSoft]];
      b.forEach(([l, f], i) => chip([130, 250, 430][i], 330, l, { p: P(t, .8 + i * .2, 1.2 + i * .2), size: 21, fill: f }));
      const press = t > 2.6 && t < 3.0;
      if (t > 1.8) { ctx.save(); ctx.translate(lerp(600, 175, P(t, 1.8, 2.6, E.inOut)), lerp(480, 340, P(t, 1.8, 2.6, E.inOut))); cursor(0, 0, { click: P(t, 2.6, 3.2, E.lin) }); ctx.restore(); }
      const modes = ['ask first', 'edits allowed', 'autopilot', 'plan only'];
      modes.forEach((l, i) => chip(1000, 150 + i * 70, l, { p: P(t, 3.4 + i * .3, 3.8 + i * .3), align: 'center', size: 23, fill: i === 0 ? C.limeSoft : C.card }));
      text('a mode per conversation', 1000, 450, { font: F.hand(32), align: 'center', p: P(t, 4.6, 5.3, E.lin) });
      text('tests and builds run on their own', 340, 470, { font: F.hand(30), align: 'center', c: C.ink2, p: P(t, 5.0, 5.8, E.lin) });
      caption('A migration, a push, a deploy: humans approve what matters.', t, 1.0, 8.6, { hl: 'humans approve', size: 31 });
    } },
    { d: 8.8, draw(t) {
      const ppl = [['PM', 'bun', C.pink], ['developer', 'short', C.lime], ['client', 'curly', C.amber]];
      ppl.forEach(([l, h, s], i) => { person(150, 150 + i * 160, .55, { p: P(t, .1 + i * .3, .5 + i * .3), hair: h, shirt: s, mood: 'happy' }); chip(270, 170 + i * 160, l + ' on Shop Acme', { p: P(t, .4 + i * .3, .8 + i * .3), size: 19, fill: C.card }); });
      browser(560, 110, 360, 250, { p: P(t, 1.4, 2.0), url: 'dates.shop.acme.test' });
      text('a live preview of every branch', 740, 410, { font: F.hand(30), align: 'center', p: P(t, 2.2, 2.9, E.lin) });
      text('clients see the site, not the code', 740, 450, { font: F.hand(30), align: 'center', c: C.ink2, p: P(t, 2.6, 3.3, E.lin) });
      ['Cipi', 'Boogle', 'Hackly', 'Johnny', 'Cloudflare', 'Hetzner'].forEach((l, i) => chip(1090, 130 + i * 62, l, { p: P(t, 3.4 + i * .25, 3.8 + i * .25), align: 'center', size: 21, fill: i < 4 ? C.limeSoft : C.card }));
      text('attached infrastructure', 1090, 530, { font: F.hand(28), align: 'center', p: P(t, 5.0, 5.6, E.lin) });
      caption('A role per project, a preview per branch, the infrastructure attached.', t, 1.0, 8.8, { hl: 'A role per project', size: 29 });
    } },
    { d: 7.4, draw(t) {
      server(180, 170, 220, 250, { p: P(t, .1, .6), mood: 'grin' }); brandMark(290, 150, .6, { p: P(t, .5, .9) });
      text('one Ubuntu server, one script', 290, 480, { font: F.hand(32), align: 'center', p: P(t, .8, 1.5, E.lin) });
      const it = ['each person’s own agent account', 'passwords, files, SSH, backups', '2FA, passkeys, single sign-on', 'open source, MIT, yours'];
      it.forEach((l, i) => { check(560, 192 + i * 76, .7, { p: P(t, 1.4 + i * .45, 1.7 + i * .45) }); text(l, 590, 204 + i * 76, { font: F.hand(38), p: P(t, 1.5 + i * .45, 2.1 + i * .45, E.lin) }); });
      caption('Your code, your clients, your keys: on your server.', t, 1.0, 7.4, { hl: 'on your server.' });
    } },
    { d: 6.2, draw(t) { endCard(t, 'Your whole studio on one server.', 'your AI agent does the work · your team decides', { size: 54, ul: 'on one server.' }); } },
  ],
});
