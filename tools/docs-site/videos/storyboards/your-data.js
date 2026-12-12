/* Studio and trust: an AI agent near your clients' code, and the rules that keep it safe. */
boot({
  scenes: [
    { d: 4.6, draw(t) {
      titleCard(t, 'Security · GDPR · ownership', 'An AI agent near your clients’ code?', { sub: 'here is who holds the keys', ul: 'clients’ code?', size: 58 });
    } },
    { d: 8.4, draw(t) {
      for (let i = 0; i < 3; i++) { const x = 220 + i * 420; person(x, 200, .8, { p: P(t, .2 + i * .3, .6 + i * .3), hair: ['bun', 'short', 'curly'][i], shirt: [C.pink, C.lime, C.amber][i] }); key(x + 70, 330, .7, { p: P(t, .8 + i * .3, 1.2 + i * .3), fill: [C.pink, C.lime, C.amber][i] }); text(['Maria’s account', 'Luca’s account', 'Sara’s account'][i], x, 440, { font: F.hand(32), align: 'center', p: P(t, 1.0 + i * .3, 1.6 + i * .3, E.lin) }); }
      text('each one signs in to their own agent: Studio never brokers credentials', 640, 530, { font: F.hand(34), align: 'center', c: C.ink2, p: P(t, 3.0, 4.0, E.lin) });
      caption('Each person works with their own agent account, in their own workspace.', t, .9, 8.4, { hl: 'their own agent account', size: 30 });
    } },
    { d: 8.2, draw(t) {
      card(110, 140, 470, 200, { p: P(t, .2, .6), title: 'The agent asks before it runs', sub: 'git push origin main', lines: 1, fill: C.amberSoft });
      [['Allow', C.limeSoft, 30], ['Always allow', C.card, 150], ['Deny', C.redSoft, 330]].forEach(([l, f, dx], i) => chip(110 + dx, 290, l, { p: P(t, .6 + i * .15, .9 + i * .15), size: 20, fill: f }));
      const it = ['migrations', 'pushes', 'deploys', 'anything that can’t be undone'];
      it.forEach((l, i) => { check(730, 170 + i * 70, .7, { p: P(t, 1.4 + i * .4, 1.7 + i * .4) }); text(l, 760, 182 + i * 70, { font: F.hand(38), p: P(t, 1.5 + i * .4, 2.1 + i * .4, E.lin) }); });
      caption('Anything that can’t be undone waits for a person.', t, .9, 8.2, { hl: 'waits for a person.' });
    } },
    { d: 8.4, draw(t) {
      const roles = [['PM', 'asks and approves', C.pink, 'bun'], ['developer', 'codes in a workspace', C.lime, 'short'], ['client', 'sees the preview only', C.amber, 'curly']];
      roles.forEach(([r, s, c, h], i) => { const x = 230 + i * 410; person(x, 190, .8, { p: P(t, .2 + i * .3, .6 + i * .3), hair: h, shirt: c }); chip(x, 350, r + ' on Shop Acme', { p: P(t, .6 + i * .3, 1.0 + i * .3), align: 'center', size: 22, fill: C.card }); text(s, x, 410, { font: F.hand(32), align: 'center', c: C.ink2, p: P(t, .9 + i * .3, 1.5 + i * .3, E.lin) }); });
      text('the same person can be a developer on one project and a client on another', 640, 510, { font: F.hand(30), align: 'center', p: P(t, 2.6, 3.6, E.lin) });
      caption('A role per project decides what each person sees and does there.', t, .9, 8.4, { hl: 'A role per project', size: 31 });
    } },
    { d: 8.4, draw(t) {
      server(130, 160, 210, 240, { p: P(t, .1, .6), mood: 'grin' }); brandMark(235, 140, .6, { p: P(t, .5, .9) });
      const it = [['code and previews', 'on your server'], ['passwords and files', 'in a vault, shared per project'], ['backups', 'on the schedule you set'], ['sign-in', 'passkeys, two factors, single sign-on, an audit log']];
      it.forEach(([h, s], i) => { check(470, 150 + i * 100, .9, { p: P(t, .5 + i * .5, .8 + i * .5) }); text(h, 510, 160 + i * 100, { font: F.title(30, 800), p: P(t, .6 + i * .5, 1.1 + i * .5) }); text(s, 510, 196 + i * 100, { font: F.hand(30), c: C.ink2, p: P(t, .8 + i * .5, 1.5 + i * .5, E.lin) }); });
      caption('Your clients’ code and secrets stay on one server you own.', t, .9, 8.4, { hl: 'one server you own.' });
    } },
    { d: 5.6, draw(t) { endCard(t, 'The agent works. Your team decides.', 'open source · MIT · self-hosted', { size: 52, ul: 'Your team decides.' }); } },
  ],
});
