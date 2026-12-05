<?php

return [
    'path' => '/docs/people/',
    'title' => 'People',
    'nav' => 'People',
    'h1' => 'People',
    'description' => 'Accounts are created by an administrator, or by single sign-on, and used with a password, a second factor and passkeys: no public sign-up.',
    'lead' => 'Accounts are created by an administrator, or by a provider of single sign-on that is allowed to. No public sign-up.',
    'og' => ['title' => 'People', 'kicker' => 'Docs · Set up'],
    'body' => function () { ?>

<?= shot('admin-users', 'Administration → People: name, email, access selector, git and Claude badges, projects with their roles', ['caption' => '<strong>Administration → People.</strong> <em>Access</em> is a dropdown: <em>Administrator</em>, or <em>Member · &lt;role&gt; by default</em>. <em>Projects</em> lists each project with the person\'s role there; a click opens its <em>Members &amp; roles</em>. The badges say who has added git and Claude accounts and who turned on two-factor authentication.']) ?>

<?= shot('admin-user-form', 'The New user dialog: name, email, access and an optional handle', ['caption' => '<strong>New user.</strong> Name, email and access; the handle is optional and comes from the login of their first git account, or their email.']) ?>

<ol class="numbered">
  <li><strong>Create the account.</strong> Name, email, access: <em>Administrator</em>, or <em>Member</em> with the
    role their memberships start with (see <a href="/docs/roles/">Roles</a>). Studio shows a one-time initial password;
    share it once, it is never shown again.</li>
  <li><strong>They sign in</strong> with email and password, change it, and add a second factor in <em>Settings →
    Security</em>: an authenticator app, a passkey or codes by email. Or they sign in with the account of the
    organisation, through <a href="/docs/single-sign-on/">single sign-on</a>, which can also create the account and
    give it its role.</li>
  <li><strong>They add their accounts</strong>: git and Claude in <em>Settings → Accounts</em> (<em>My accounts</em>
    in the user menu). Until there is an account on the host of a project's repository and a Claude account, the
    project opens on a page that says so instead of a chat. Their <a href="/docs/home-and-projects/">Home</a> lists what is
    missing.</li>
  <li><strong>They get on projects.</strong> An administrator puts them on a project, with their role there, in the
    project's <a href="/docs/project-settings/#setup-members">Settings → Members &amp; roles</a> or when creating it. Studio shows the
    projects they are on; the first open builds the workspace.</li>
</ol>

<?= shot('login', 'The login page: Continue with Checkin, a passkey, or the email and password', ['caption' => '<strong>Sign in.</strong> A provider of single sign-on when there is one, a passkey, or the email and password.']) ?>
<?php },
];
