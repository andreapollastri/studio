<?php

return [
    'path' => '/docs/git/',
    'title' => 'Git: one dashboard for every host',
    'nav' => 'Git',
    'h1' => 'Git',
    'description' => 'Pull requests waiting for your review, issues, notifications, repositories, pipelines and releases across GitHub, GitLab, Bitbucket, Azure DevOps and Hub.',
    'lead' => '<em>Tools → Git</em>: what waits for you on the git hosts you work with, and the actions to clear it, with your own accounts on any of them, in one dashboard.',
    'og' => ['title' => 'Git', 'kicker' => 'Docs · Tools'],
    'body' => function () { ?>

<?= shot('git', 'Tools → Git, Overview on GitHub: the account picker at the top, pull requests waiting for review, your own, issues assigned to you', ['caption' => '<strong>Tools → Git.</strong> The account picker at the top moves between your accounts, on every host; <em>Overview</em> lists what waits for you there.']) ?>
<ol>
  <li><strong>Which hosts.</strong> GitHub, GitLab (gitlab.com or self-managed), Bitbucket Cloud, Azure DevOps and
    <a href="https://hub.web.ap.it">Hub</a>: all five, always, for everyone.</li>
  <li><strong>Your accounts.</strong> In <em>Settings → Accounts → Git</em> (<em>My accounts</em> on the Git page leads
    there), <em>Add an account</em>: the host, a name
    (<em>Personal</em>, <em>Work</em>, <em>Client X</em>), the token described below and, if you want, the name
    and email your commits carry with that account. Left empty, Studio takes them from the provider (your primary
    or commit email, or the provider's noreply address) and otherwise from your Studio profile. Add as many accounts
    as you work with, on as many hosts; only you see them. Check, edit and remove them there too.</li>
  <li><strong>Work.</strong> Pick the account at the top: the picker holds all your accounts, on every host, and
    moves between them. <em>Overview</em> lists what waits for you: pull requests
    asking for your review, your open ones, issues assigned to you. The other tabs: pull requests and issues across
    every repository (whose: waiting for my review, opened by me, assigned to me…; which state), notifications or
    to-dos, and the repositories, each with its pull requests, issues, branches, pipelines and releases.</li>
</ol>
<div class="defs">
  <dl><dt>Pull and merge requests</dt><dd>Read the description and the whole conversation, the changes (diff), comment,
    approve or request changes, ask for reviewers, merge (merge commit, squash or rebase, deleting the branch),
    close and reopen, edit title, description and labels.</dd></dl>
  <dl><dt>Issues and work items</dt><dd>Read with the comments, comment, assign to yourself, edit title, description
    and labels, close and reopen (Azure DevOps: change the state), create one in any repository.</dd></dl>
  <dl><dt>Repositories</dt><dd>Create (in your namespace or an organisation, group, workspace or project), clone
    addresses, archive, delete; branches (create from another, open a pull request from one, delete); pipelines
    (start one on a branch, read the jobs, retry, cancel); releases (with notes, publish a draft, delete).</dd></dl>
</div>
<p>Titles open the page on the provider in a new tab. What Studio reads stays fresh for two minutes; whatever you do
  from the page clears it. Every action is written to Studio's log with who did it and with which account. A
  project's own repository is also in its <a href="/docs/home-and-projects/#work-repository">Repository</a> tab, and
  <a href="/docs/home-and-projects/">Home</a> shows a card per account with what waits there.</p>

<h2 id="git-github">GitHub</h2>
<p>Overview, pull requests, issues, notifications, repositories with branches, Actions runs and releases.</p>
<ol>
  <li><a href="https://github.com/settings/tokens">github.com → Settings → Developer
    settings → Personal access tokens → Tokens (classic)</a> → <em>Generate new token (classic)</em>.</li>
  <li>Scopes: <code>repo</code>, <code>workflow</code>, <code>read:org</code>, <code>user:email</code> (the commit email)
    and <code>notifications</code>; administrators add <code>admin:repo_hook</code> (site deploys) and
    <code>delete_repo</code> (to delete repositories from Studio). The same token clones and pushes in your
    workspaces (<a href="/docs/git-hosts/#setup-git-github">The git hosts</a>).</li>
  <li>A fine-grained token works too, for the repositories it names (Contents, Issues, Pull requests, Actions:
    read and write; Metadata: read), but GitHub does not let it read notifications.</li>
</ol>
<p>Organisations with SAML single sign-on want the token authorised for them: <em>Configure SSO</em> next to it.</p>

<h2 id="git-gitlab">GitLab</h2>
<p>gitlab.com or a self-managed GitLab: overview, merge requests, issues, to-dos, projects with branches, pipelines and releases.</p>
<ol>
  <li>GitLab → <em>Preferences → Access tokens → Add new token</em>, with an expiry date.</li>
  <li>Scope <code>api</code> (everything on this page). <code>read_api</code> lets you look without acting.</li>
  <li>In Studio: the token and, for a self-managed GitLab, its address (<code>https://gitlab.example.com</code>).</li>
</ol>
<p>Merging <em>when the pipeline succeeds</em> sets auto-merge; deleting a project follows the instance's
  delayed-deletion setting.</p>

<h2 id="git-bitbucket">Bitbucket</h2>
<p>Bitbucket Cloud: overview, your pull requests and those waiting for your review, repositories with pull requests, issues, branches and Pipelines.</p>
<ol>
  <li><a href="https://id.atlassian.com/manage-profile/security/api-tokens">Atlassian
    account → Security → API tokens</a> → <em>Create API token with scopes</em>, app <em>Bitbucket</em>.</li>
  <li>Scopes: read and write on repositories, pull requests, issues and pipelines; read on account (the commit email)
    and workspace membership; delete on repositories only to delete them from Studio.</li>
</ol>
<p>Bitbucket has no list of the pull requests waiting for your review: Studio looks for them in the 20 repositories
  updated last. Issues show for the repositories whose issue tracker is on.</p>

<h2 id="git-azure">Azure DevOps</h2>
<p>One organization per account: overview, pull requests and your votes, work items, repositories with branches and pipelines.</p>
<ol>
  <li><code>https://dev.azure.com/&lt;organization&gt;</code> → <em>User settings → Personal access tokens → New
    Token</em>, for that organization.</li>
  <li>Scopes: Code (read, write and manage), Work items (read and write), Build (read and execute), Project and team
    (read).</li>
  <li>In Studio: the organization's address and the token. Another organization is another account.</li>
</ol>
<p>Votes are those of Azure DevOps (approve, approve with suggestions, wait for author, reject); <em>Complete</em>
  merges now or sets auto-complete for when the branch policies pass. Pull requests across the organization are
  read from its first 20 projects, or from the one picked in the filter.</p>

<h2 id="git-hub">Hub</h2>
<p><a href="https://hub.web.ap.it">Hub</a>, the git platform on a server of yours: what moved last, projects, and for each repository its pipelines, branches, commits, tags, webhooks and deploy tokens. Hub has no pull requests, issues or releases: those tabs are not there.</p>
<ol>
  <li>On your Hub: <em>Settings → Access tokens → A tool that uses the API too, like Studio or Cipi</em> (the level
    <em>Git and API</em>).</li>
  <li>In Studio: the address of the Hub (<code>https://hub.example.com</code>) and the token. Another Hub is another
    account.</li>
</ol>
<div class="defs">
  <dl><dt>Pipelines</dt><dd>Every run with its commit, branch, state and duration. <em>Jobs</em> shows the steps and,
    under one that failed, the last lines it printed; <em>Logs</em> the whole output. Run one on any branch, run one
    again, cancel it.</dd></dl>
  <dl><dt>Webhooks</dt><dd>Where the Hub calls at every push, with the last answer of each. <em>Test</em> calls it now
    and says what it answered. The one Studio registers to deploy the site is among them.</dd></dl>
  <dl><dt>Deploy tokens</dt><dd>For a server that only clones one repository. The token is shown once; deleting it
    cuts that server off at once.</dd></dl>
</div>
<p>Webhooks and deploy tokens are for the owners and the maintainers of the project on the Hub, pipelines are run by
  whoever can push: what your role there does not allow is not offered.</p>
<?php },
];
