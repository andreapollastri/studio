<?php

return [
    'path' => '/docs/roles/',
    'title' => 'Roles',
    'nav' => 'Roles',
    'h1' => 'Four roles, one interface',
    'description' => 'Administrator, PM, developer and client: what each role can do, the permission preset it starts with, and why a role belongs to a project.',
    'lead' => 'A role decides whether a person can chat on a project and how much Claude may do before asking. An administrator is one everywhere; everyone else has a role per project.',
    'og' => ['title' => 'Four roles, one interface', 'kicker' => 'Docs · Start'],
    'body' => function () { ?>

<div class="table-wrap">
  <table>
    <thead><tr><th>Role</th><th>Can</th><th>Permission preset</th></tr></thead>
    <tbody>
      <tr><td><strong>Administrator</strong></td><td>Everything, on every project, without being a member: the projects and their <em>Settings</em> tab, members and roles, people, service accounts; a workspace on every project; the <a href="/docs/connectors/">infrastructure connectors</a>, whose pages no other role sees</td><td><code>acceptEdits</code></td></tr>
      <tr><td><strong>PM</strong></td><td>On the projects where they are PM: chat, approve; preview, changes and history, terminal and files of their own workspace; the <em>Repository</em> tab; what is shared with the project's PMs</td><td><code>default</code>: Claude asks before edits and before commands it may not run on its own</td></tr>
      <tr><td><strong>Developer</strong></td><td>The same as a PM, with the developer's preset: implement, test, open pull requests; and the project's SSH connections</td><td><code>acceptEdits</code>: edits run, commands still ask</td></tr>
      <tr><td><strong>Client</strong></td><td>Look: the project site as preview, its Larapilot or Partitura dashboard, and what is shared with the project's clients in its <em>Access</em> and <em>Infrastructure</em> tabs; no chat, no workspace, no repository</td><td>—</td></tr>
    </tbody>
  </table>
</div>

<?= clips(['roles'], ['caption' => '<strong>In motion.</strong> Luca’s projects with his role on each, the role an administrator sets per project, and what a client sees.']) ?>

<h3 id="roles-per-project">A role per project</h3>
<p>A person is either an <strong>administrator</strong>, who sees and runs everything on every project, or a
  <strong>member</strong>, whose role is the project's: a developer on one project may be the PM of another and a
  client on a third. An administrator sets it in the project's <a href="/docs/project-settings/#setup-members">Settings → Members &amp;
  roles</a>, or in the form of a new project. The role on the person (<em>Administration → People</em>, column
  <em>Access</em>) says only <em>Administrator</em> or <em>Member · &lt;role&gt; by default</em>: the role a new
  membership starts with. Changing it leaves the roles on each project as they are.</p>
<?= shot('projects-roles', 'Luca\'s Projects page: project cards, Developer on Shop Acme and PM on Loyalty', ['caption' => '<strong>One person, several roles.</strong> Luca\'s projects: he develops Shop Acme, Supplier Portal and the two APIs, and he is the PM of Loyalty. Each card says his role there, and the chat, the presets and the tabs follow it.']) ?>
<p>Everything that belongs to a project reads the role on that project:</p>
<ul>
  <li>the chat and the workspace, for PMs and developers, and the project's <a href="/docs/home-and-projects/#work-repository">Repository</a>
    tab with them;</li>
  <li>the permission preset a new conversation starts with, and the modes it may switch to;</li>
  <li>the project's <a href="/docs/project-settings/#setup-mcp">MCP servers</a>, given by role;</li>
  <li>passwords, drive folders and SSH connections shared with the project by role;</li>
  <li>the <a href="/docs/attached-infrastructure/">infrastructure attached to the project</a>: who sees it and who acts on it.</li>
</ul>
<p>The <a href="/docs/ssh/">SSH terminal</a> opens to administrators, to developers by default, and to whoever is a
  developer on at least one project; a project's SSH connections open only to its developers. A change of role
  counts from the person's next click. Memberships from before roles were per project kept the role their person
  had.</p>

<p>Presets map to Claude Code's <code>--permission-mode</code> and are set per role in <code>config/studio.php</code>.
  A conversation starts with the preset of the person's role on the project; <a href="/docs/chat/#work-settings">Model &amp;
  mode</a> switches it among the modes that role may use (all four for administrators, PMs and developers). The skills of Larapilot or Partitura and the repository's
  own are typed as slash commands; see <a href="/docs/chat/#work-skills">Skills &amp; Claude's questions</a>.</p>

<?= callout(<<<'HTML'
<p><strong>One Claude per person.</strong> Every conversation drives the Claude Code signed in with that
          person's own plan or key, inside that person's workspace, billed to that person. Studio never holds a shared
          Anthropic account behind the interface, and a subscription is never shared between people: that is what
          <a href="/docs/accounts/#setup-claude-terms">Anthropic's terms</a> require and what keeps usage and cost attributable.</p>
HTML) ?>
<?php },
];
