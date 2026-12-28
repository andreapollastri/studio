<?php

return [
    'path' => '/docs/git-hosts/',
    'title' => 'The git hosts',
    'nav' => 'The git hosts',
    'h1' => 'The git hosts',
    'description' => 'GitHub, GitLab, Bitbucket Cloud, Azure DevOps and Hub on Studio: the tokens each person and each service account needs, and what Studio does with them.',
    'lead' => 'Projects live on GitHub, GitLab, Bitbucket Cloud or Azure DevOps, the same remote forges <a href="https://larapilot.web.ap.it/docs/integrations/#forges-and-notifications">Larapilot integrates with</a>, or on <a href="https://hub.web.ap.it">Hub</a>, the git platform of the same family on a server of yours. All five are always there: a project\'s repository may live on any of them, and a team on several at once. Every person adds their own accounts in <em>Settings → Accounts → Git</em>, as many as they work with (see <a href="/docs/accounts/#setup-accounts-git">Git accounts</a>); administrators add the team\'s <a href="#setup-git-service">service accounts</a>.',
    'og' => ['title' => 'The git hosts', 'kicker' => 'Docs · Set up'],
    'body' => function () { ?>

<div class="table-wrap">
  <table>
    <thead><tr><th>Provider</th><th>Repositories</th><th>A new one goes to</th><th>The agent's tools</th><th>Push webhook</th></tr></thead>
    <tbody>
      <tr><td><strong>GitHub</strong></td><td><code>https://github.com/owner/repo</code></td><td>Your account or an organization</td><td><code>gh</code>, with <code>GH_TOKEN</code></td><td>Repository webhook, HMAC signature</td></tr>
      <tr><td><strong>GitLab</strong></td><td><code>https://gitlab.com/group/sub/repo</code>, or your own GitLab</td><td>Your namespace or a group / subgroup</td><td><code>glab</code>, with <code>GITLAB_TOKEN</code> (and <code>GITLAB_HOST</code> when self-managed)</td><td>Project hook on the deploy branch, secret token</td></tr>
      <tr><td><strong>Bitbucket Cloud</strong></td><td><code>https://bitbucket.org/workspace/repo</code></td><td>A workspace, or one of its projects</td><td>The REST client of Larapilot or Partitura, with <code>BITBUCKET_ACCESS_TOKEN</code>; no CLI</td><td>Repository webhook on <code>repo:push</code>, HMAC signature</td></tr>
      <tr><td><strong>Azure DevOps</strong></td><td><code>https://dev.azure.com/org/project/_git/repo</code></td><td>A project of the organization</td><td><code>az repos</code> (Azure CLI + azure-devops), with <code>AZURE_DEVOPS_EXT_PAT</code></td><td>Service hook on <code>git.push</code>, secret header</td></tr>
      <tr><td><strong>Hub</strong></td><td><code>https://hub.example.com/git/project/repo.git</code>, on your own Hub</td><td>A project of the Hub you own or maintain</td><td><code>git</code>, and Hub's API with <code>HUB_TOKEN</code> and <code>HUB_URL</code>; no CLI</td><td>Repository webhook on the deploy branch, HMAC signature</td></tr>
    </tbody>
  </table>
</div>

<p>The installer asks for the host of the first administrator's token, with the address of a self-managed GitLab, the
  Azure DevOps organization or the address of your Hub, checks the token there (it becomes their first account) and installs that host's
  CLI; the CLI of another host is installed the first time a workspace on it needs it. In every workspace the token of the person's
  account on the repository's host is in the
  environment three ways: for git, through the askpass helper and with the user name the provider expects
  (<code>x-access-token</code>, <code>oauth2</code>, <code>x-bitbucket-api-token-auth</code>); for the CLI; and for
  the integration of Larapilot or Partitura (which have none for Hub: it has no pull requests to open). A repository Studio creates gets that integration turned on in its first
  commit (<code>larapilot:settings-set --gitlab=YES</code>, <code>partitura:settings-set --gitlab=YES</code> and so on);
  in an existing repository the team turns it on once and commits <code>.larapilot/config.yaml</code> or
  <code>.partitura/config.yaml</code>.</p>

<h3 id="setup-git-service">Service accounts</h3>
<p>A project site is cloned, given its push webhook and deployed with one git account. An administrator's own token
  works, but it goes when they leave. In <em>Administration → Connectors → Git hosting</em> administrators keep the
  team's own tokens instead: a bot user, a project or group access token. Service accounts create repositories,
  register the webhooks and deploy the sites, whoever the administrator is. They are offered first in the new-project
  form and in the project's <em>Settings → General → Deployed with</em>. Nobody commits with them: people work with
  their own accounts. A service account that deploys projects cannot be removed until those projects use another
  one. Its token needs the administrators' scopes below.</p>

<h3 id="setup-git-github">GitHub</h3>
<p><strong>Organizations.</strong> A new repository goes to your account or to an organization you belong to; the form
  lists the organizations your token can see, and creating a repository there needs the right to do so in that
  organization. Organizations that restrict fine-grained tokens approve them in <em>Organization settings → Personal
  access tokens</em>. With SAML single sign-on, a classic token must be authorized for the organization
  (<em>Configure SSO</em> next to the token).</p>
<ol class="numbered">
  <li><strong>Where.</strong> GitHub → Settings → Developer settings → Personal access tokens → Fine-grained tokens →
    Generate new token.</li>
  <li><strong>Resource owner.</strong> The organization that owns the projects, or your account. A fine-grained token
    reaches one owner: when projects live in several organizations, use a classic token with <code>repo</code>,
    <code>read:org</code> and <code>admin:repo_hook</code>.</li>
  <li><strong>Repository access.</strong> The repositories of the projects, or all of them; administrators who create
    repositories need all of them.</li>
  <li><strong>Permissions, everyone.</strong> Contents read and write, Pull requests read and write, Metadata read.</li>
  <li><strong>Permissions, administrators.</strong> Also Administration read and write (new repositories) and Webhooks
    read and write (the deploy webhook).</li>
</ol>

<h3 id="setup-git-gitlab">GitLab</h3>
<p><strong>Groups.</strong> A new repository goes to your personal namespace or to a group or subgroup where you are at
  least Developer and the group lets that role create projects; the form lists those groups by their full path. A
  self-managed GitLab is the address given with the account (<code>https://git.example.com</code>; the installer's
  <code>STUDIO_GIT_URL</code> for the first administrator's), and the agent's <code>glab</code> gets it as
  <code>GITLAB_HOST</code>. Registering the deploy webhook needs the Maintainer role
  on the repository.</p>
<ol class="numbered">
  <li><strong>Where.</strong> On your GitLab: avatar → Edit profile → Access tokens → Add new token.</li>
  <li><strong>Scope.</strong> <code>api</code>: clone and push, merge requests through <code>glab</code> and Larapilot,
    and for administrators the new repositories and the webhook. <code>read_repository</code> and
    <code>write_repository</code> alone let git work, not merge requests.</li>
  <li><strong>Expiration.</strong> GitLab asks for a date. Replace the token in Studio before it expires.</li>
  <li><strong>Copy it</strong> into <em>Settings → Accounts → Git → Add an account → GitLab</em>. It starts with
    <code>glpat-</code>.</li>
</ol>

<h3 id="setup-git-bitbucket">Bitbucket Cloud</h3>
<p><strong>Workspaces and projects.</strong> A Bitbucket repository belongs to a workspace and to one of its projects.
  The form lists the workspaces you belong to and their projects: a workspace alone puts the repository in its oldest
  project, a project puts it there. Creating repositories needs a workspace role that allows it; registering the
  webhook needs admin rights on the repository.</p>
<ol class="numbered">
  <li><strong>Where.</strong> id.atlassian.com → Account settings → Security → Create and manage API tokens →
    <em>Create API token with scopes</em> → Bitbucket. API tokens replace app passwords: git signs in with the token as
    <code>x-bitbucket-api-token-auth</code>, the REST API with the token as a bearer.</li>
  <li><strong>Scopes, everyone.</strong> <code>read:user</code>, <code>read:workspace</code>, <code>read:repository</code>,
    <code>write:repository</code>, <code>read:pullrequest</code>, <code>write:pullrequest</code> (each ends in
    <code>:bitbucket</code>).</li>
  <li><strong>Scopes, administrators.</strong> Also <code>read:project</code>, <code>admin:repository</code> (new
    repositories), <code>read:webhook</code>, <code>write:webhook</code> and <code>delete:webhook</code> (the deploy
    webhook).</li>
  <li><strong>Expiration.</strong> Up to a year. Replace the token in Studio before it expires.</li>
</ol>

<h3 id="setup-git-azure">Azure DevOps</h3>
<p><strong>Organization and projects.</strong> An Azure DevOps account belongs to one organization, given with the
  account (<code>https://dev.azure.com/acme</code>; <code>acme.visualstudio.com</code> addresses work too; the
  installer's <code>STUDIO_GIT_URL</code> for the first administrator's). Another organization is another account.
  Repositories live in the organization's projects: the form lists them, and a new repository follows the visibility
  of its project. A project's address must be in the organization of the account that creates or deploys it. Creating repositories needs the <em>Create
  repository</em> permission on the project; registering the push service hook needs Project Administrator.</p>
<ol class="numbered">
  <li><strong>Where.</strong> <code>https://dev.azure.com/&lt;organization&gt;</code> → User settings → Personal access
    tokens → New Token.</li>
  <li><strong>Organization.</strong> This Studio's, or all accessible organizations.</li>
  <li><strong>Scopes, everyone.</strong> Custom defined → Code → Read &amp; write.</li>
  <li><strong>Scopes, administrators.</strong> Code → Read, write &amp; manage, and Project and Team → Read.</li>
  <li><strong>Expiration.</strong> At most a year, or less when the organization's policy says so.</li>
</ol>
<p>The login on Azure DevOps is the account's e-mail address; the handle is its first part
  (<code>maria.rossi@acme.com</code> → <code>maria-rossi</code>).</p>

<h3 id="setup-git-hub">Hub</h3>
<p><strong>Your own, always with its address.</strong> <a href="https://hub.web.ap.it">Hub</a> keeps repositories, private
  packages and pipelines on a server of yours: there is no public one, so an account says where it is
  (<code>https://hub.example.com</code>; the installer's <code>STUDIO_GIT_URL</code> for the first administrator's).
  Studio talks to its API, so the Hub must be at a release that has <code>/api/v1</code>: with an older one, or with
  another site at that address, adding the account says so.</p>
<p><strong>Projects.</strong> A repository belongs to a project of the Hub, and follows its members. The form lists the
  projects you own or maintain: a new repository goes to one of them, always private. Creating repositories and
  registering the deploy webhook need the owner or the maintainer role there; writing code needs the developer role.</p>
<ol class="numbered">
  <li><strong>Where.</strong> On your Hub: Settings → Access tokens → <em>A tool that uses the API too, like Studio or
    Cipi</em>, which is the level <em>Git and API</em>. A token of the other two levels clones and pushes, but opens
    no API: Studio refuses it with the reason Hub gives.</li>
  <li><strong>Name and expiry.</strong> Name it after this Studio. When it has an expiry date, replace it in Studio
    before then.</li>
  <li><strong>Copy it</strong> into <em>Settings → Accounts → Git → Add an account → Hub</em>, with the address. It
    starts with <code>hub_pat_</code>. A deploy token (<code>hub_dep_</code>) reads one repository and nothing else: it
    is not enough here.</li>
</ol>
<p>The login on Hub is the account's e-mail address. The Hub calls Studio's webhook from its own server: Studio's
  address has to be on the public internet, or in a network that Hub allows
  (<a href="https://hub.web.ap.it/docs/webhooks/">Hub's webhooks</a>).</p>
<?php },
];
