/* What is Studio? A client request on Wednesday, a pull request on Thursday, and nobody leaves the browser. */
const S = (n) => '/docs/img/shots/' + n + '.webp';
function permissionCard(x, y, t, a) {
  card(x, y, 470, 200, { p: P(t, a, a + .4), title: 'The agent asks before it runs', sub: 'php artisan migrate:fresh --seed', lines: 1, fill: C.amberSoft });
  [['Allow', C.limeSoft, 30], ['Always allow', C.card, 150], ['Deny', C.redSoft, 330]].forEach(([l, f, dx], i) => chip(x + dx, y + 150, l, { p: P(t, a + .4 + i * .15, a + .7 + i * .15), size: 20, fill: f }));
}
boot({
  scenes: [
    { d: 5.2, draw(t) {
      brandMark(640, 230, 2.2, { p: P(t, .2, 1.0, E.lin) });
      heading('Meet studio.', 640, 420, t, .9, { size: 92 });
      text('your whole studio on one server: your AI agent does the work, your team decides', 640, 492, { font: F.hand(36), align: 'center', c: C.ink2, p: P(t, 1.8, 3.0, E.lin) });
    } },
    { d: 7.6, draw(t) {
      person(200, 250, 1.0, { p: P(t, .1, .6), hair: 'curly', shirt: C.amber, mood: 'happy' });
      text('the client', 200, 440, { font: F.hand(32), align: 'center', p: P(t, .5, 1.0, E.lin) });
      bubble(270, 70, 380, 96, { p: P(t, .7, 1.2), tail: [240, 190], text: ['Can we filter orders', 'by date? By Friday?'], size: 30 });
      envelope(620, 280, .8, { p: P(t, 1.6, 2.0) });
      arrow(700, 280, 880, 280, { p: P(t, 2.0, 2.6), bend: -.15 });
      person(1020, 250, 1.0, { p: P(t, 2.2, 2.7), hair: 'bun', shirt: C.pink, hairC: C.skin3, mood: t > 3.6 ? 'worried' : 'happy' });
      text('Maria, the PM', 1020, 440, { font: F.hand(32), align: 'center', p: P(t, 2.6, 3.1, E.lin) });
      text('not a developer', 1020, 480, { font: F.hand(30), align: 'center', c: C.red, p: P(t, 3.6, 4.2, E.lin) });
      caption('A request on Wednesday. The PM isn’t a developer.', t, .9, 7.6, { hl: 'isn’t a developer.' });
    } },
    { d: 9.0, draw(t) {
      const map = screen(50, 70, 720, 480, { p: P(t, .1, .5), img: S('chat-top'), url: 'studio.agency.test/p/shop-acme', focus: [.46, .3, 1.55], k: P(t, .8, 1.9) });
      robot(900, 330, .8, { p: P(t, 1.8, 2.3), talk: t > 2.4 && t < 6 });
      const steps = ['a story', 'a plan', 'the code', 'the tests', 'a pull request'];
      steps.forEach((l, i) => chip(1110, 150 + i * 72, l, { p: P(t, 2.4 + i * .55, 2.8 + i * .55), align: 'center', size: 22, fill: i === 4 ? C.lime : C.card, icon: 'check' }));
      caption('She asks in plain words. The agent writes the story, the plan and the code.', t, .9, 9.0, { hl: 'plain words.', size: 30 });
    } },
    { d: 8.2, draw(t) {
      permissionCard(110, 140, t, .2);
      if (t > 1.6) { ctx.save(); const k = P(t, 1.6, 2.6, E.inOut); ctx.translate(lerp(520, 150, k), lerp(480, 300, k)); cursor(0, 0, { click: P(t, 2.7, 3.3, E.lin) }); ctx.restore(); }
      text('tests and builds run on their own;', 345, 420, { font: F.hand(30), align: 'center', p: P(t, 3.2, 3.9, E.lin) });
      text('what can’t be undone, asks', 345, 458, { font: F.hand(30), align: 'center', c: C.ink2, p: P(t, 3.6, 4.3, E.lin) });
      const modes = [['ask first', C.limeSoft], ['edits allowed', C.card], ['autopilot', C.card], ['plan only', C.card]];
      modes.forEach(([l, f], i) => chip(980, 160 + i * 78, l, { p: P(t, 2.0 + i * .3, 2.4 + i * .3), align: 'center', size: 24, fill: f }));
      text('a mode per conversation', 980, 500, { font: F.hand(30), align: 'center', p: P(t, 3.6, 4.3, E.lin) });
      caption('A migration, a push, a deploy: the agent asks, a person decides.', t, .9, 8.2, { hl: 'a person decides.', size: 31 });
    } },
    { d: 8.2, draw(t) {
      const map = screen(50, 70, 720, 480, { p: P(t, .1, .5), img: S('client-view'), url: 'dates.shop.acme.test', focus: [.8, .27, 1.7], k: P(t, .8, 1.9) });
      if (t > 2.2) { const [x, y] = map(.82, .28); ring(x, y, 210, 34, { p: P(t, 2.2, 2.9), c: C.limeInk }); }
      person(1000, 230, .95, { p: P(t, 2.6, 3.1), hair: 'curly', shirt: C.amber, mood: 'grin' });
      bubble(880, 60, 280, 70, { p: P(t, 3.3, 3.7), tail: [980, 150], text: 'Perfect, ship it!', size: 30 });
      text('a live preview of the branch,', 1000, 450, { font: F.hand(30), align: 'center', p: P(t, 4.0, 4.7, E.lin) });
      text('on the client’s domain if they want', 1000, 490, { font: F.hand(30), align: 'center', c: C.ink2, p: P(t, 4.4, 5.1, E.lin) });
      caption('Thursday: the client tries it on a live preview — and never sees the code.', t, .9, 8.2, { hl: 'never sees the code.', size: 29 });
    } },
    { d: 8.0, draw(t) {
      const map = screen(50, 70, 720, 480, { p: P(t, .1, .5), img: S('project-infrastructure'), url: 'studio.agency.test/p/shop-acme/infrastructure', focus: [.3, .45, 1.6], k: P(t, .8, 1.9) });
      if (t > 2.2) { const [x, y] = map(.18, .46); ring(x, y, 130, 125, { p: P(t, 2.2, 3.0), c: C.limeInk }); }
      ['Cipi · the app', 'Boogle · its errors', 'Johnny · its bucket', 'Hackly · its findings', 'Cloudflare · its zone'].forEach((l, i) => chip(1040, 150 + i * 72, l, { p: P(t, 2.6 + i * .3, 3.0 + i * .3), align: 'center', size: 21, fill: i < 4 ? C.limeSoft : C.card }));
      caption('Everything the project runs on, attached — with only the actions each role is given.', t, .9, 8.0, { hl: 'attached', size: 28 });
    } },
    { d: 7.0, draw(t) {
      const cols = [['one server', () => server(160, 160, 180, 200, { p: P(t, .2, .7), mood: 'grin' }), 'one script, one DNS record'], ['their own agent', () => robot(640, 250, .8, { p: P(t, .6, 1.1) }), 'each person signs in with theirs'], ['a role per project', () => { for (let i = 0; i < 3; i++) person(960 + i * 70, 250, .45, { p: P(t, 1.0 + i * .15, 1.4 + i * .15), hair: ['bun', 'short', 'curly'][i], shirt: [C.pink, C.lime, C.amber][i] }); }, 'PM here, client there']];
      cols.forEach(([h, draw, sub], i) => { draw(); text(h, 250 + i * 390, 420, { font: F.title(32, 800), align: 'center', p: P(t, .5 + i * .4, 1.0 + i * .4) }); text(sub, 250 + i * 390, 465, { font: F.hand(30), align: 'center', c: C.ink2, p: P(t, .9 + i * .4, 1.6 + i * .4, E.lin) }); });
      caption('One server you own, each person’s own agent, a role per project.', t, .9, 7.0, { hl: 'One server you own', size: 30 });
    } },
    { d: 5.6, draw(t) { endCard(t, 'Your whole studio on one server.', 'your AI agent does the work · your team decides', { size: 54, ul: 'on one server.' }); } },
  ],
}, [S('chat-top'), S('client-view'), S('project-infrastructure')]);
