<?php

return [
    'path' => '/docs/concepts/',
    'title' => 'Concepts',
    'nav' => 'Concepts',
    'h1' => 'Five words',
    'description' => 'Project, workspace, conversation, bridge and project site: the five words Studio is made of, and where each one runs.',
    'lead' => 'Everything in Studio is one of these.',
    'og' => ['title' => 'Five words', 'kicker' => 'Docs · Start'],
    'body' => function () { ?>

<div class="layers">
  <div class="layer">
    <strong>Project</strong>
    <p>A Laravel repository with Larapilot installed, or a Symfony one with Partitura, on any of the four git hosts,
      its deploy branch, the PHP version and database it needs, the staging site where the deploy branch runs, and the people on it, each with a role
      there: PM, developer or client. An administrator creates it and Studio gives it a key (<code>shop-k2mx7p</code>)
      that names its hosts and its place on the server. Its page has tabs for the workspace, the repository, the
      infrastructure and the access of the person's role, and for administrators its settings. Studio itself never
      commits to the repository: people and their agents do, with their own accounts.</p>
  </div>
  <div class="layer">
    <strong>Workspace</strong>
    <p>One clone per person × project on the server, under a Linux user of that person: the repository on the deploy
      branch, dependencies installed, a database of its own copied from the project site, Claude Code running with
      that person's credential, the bridge. Served at <code>&lt;user&gt;-&lt;key&gt;.&lt;domain&gt;</code>. A PM
      has one just like a developer: the skills that write the PRD or approve a story need a checkout to commit to.</p>
  </div>
  <div class="layer">
    <strong>Conversation</strong>
    <p>A Claude Code session inside the workspace, kept by Studio with its transcript and its session id, so it resumes
      days later with its memory. Several conversations can live in one workspace; each is a separate session. A
      conversation may also run in a <a href="/docs/agent/#work-sandboxes">sandbox</a>: a copy of the workspace on its own branch,
      with its own database and preview.</p>
  </div>
  <div class="layer">
    <strong>Bridge</strong>
    <p>A small Node service inside the workspace. Studio sends it the person's message; it drives <code>claude</code>
      in <code>stream-json</code> mode, posts every event back to Studio, and holds a permission question until the
      person answers it. Zero dependencies, one process per conversation, released after an idle period.</p>
  </div>
  <div class="layer">
    <strong>Project site</strong>
    <p>The deploy branch, served by the same server at <code>&lt;key&gt;.&lt;domain&gt;</code>. Studio creates it
      when the project is created, registers a push webhook on its git host, and redeploys it on every push to the
      deploy branch.
      Its Larapilot or Partitura dashboard is what the PM watches; its database seeds new workspaces.</p>
  </div>
</div>

<h3>Where things live</h3>
<div class="table-wrap">
  <table>
    <thead><tr><th>Place</th><th>What runs there</th><th>What is stored there</th></tr></thead>
    <tbody>
      <tr><td><strong>Browser</strong></td><td>Studio's interface: Home, the projects with their tabs, the chat, and next to it the preview, the changes and the history, a terminal and an editor; the tools; the administration</td><td>Nothing but the session cookie</td></tr>
      <tr><td><strong>The server</strong></td><td>Caddy, Studio (Laravel 13 + Reverb), PHP-FPM pools, MariaDB and PostgreSQL, redis; one Linux user per person for their workspaces, one per project for its site; a bridge service per workspace</td><td>Accounts, projects, transcripts, permission decisions, encrypted tokens; the clones, the databases, each person's Claude login in their home</td></tr>
      <tr><td><strong>Outside</strong></td><td>The git hosts: GitHub, GitLab, Bitbucket Cloud, Azure DevOps and Hub (repositories, pull requests, the push webhook); Anthropic (Claude Code with each person's subscription or key); the clouds and services of the <a href="/docs/connectors/">connectors</a></td><td>Code, the tokens each person created, the servers</td></tr>
    </tbody>
  </table>
</div>
<?php },
];
