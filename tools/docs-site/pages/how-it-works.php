<?php

return [
    'path' => '/docs/how-it-works/',
    'title' => 'How it works',
    'nav' => 'How it works',
    'h1' => 'A request, from words to a pull request',
    'description' => 'One afternoon of a PM on Studio, screen by screen: a request in plain words becomes a story, a plan, a branch, a permission card, a diff and a pull request.',
    'lead' => 'Maria is the PM of <em>Shop Acme</em>. Here is one afternoon, screen by screen.',
    'og' => ['title' => 'A request, from words to a pull request', 'kicker' => 'Docs · Start'],
    'body' => function () { ?>

<?= clips(['ask', 'approve', 'review'], ['label' => 'Maria’s afternoon in motion: a request in plain words, a story and a plan, a permission card, the diff']) ?>

<h2 id="screen-by-screen">Screen by screen</h2>
<p>The same afternoon, one still at a time. A click on a screenshot opens it full size.</p>

<?= shot('projects', 'Maria\'s Projects page: a card per project with her role there and the state of her workspace', ['caption' => '<strong>Projects.</strong> Maria sees the projects she is on, her role on each and the state of her workspace there. Opening one creates the workspace the first time, a clone and a build in about two minutes; after that it is a click.']) ?>

<?= shot('chat-top', 'The chat with Maria\'s request and Claude\'s answer: a story written and planned', ['caption' => '<strong>Ask in plain words.</strong> "The client wants to filter orders by date range. Can we have it by Friday?" Claude reads the PRD and the backlog through the Larapilot skills, writes story US-014, plans it, and answers with an estimate. The commands it ran are folded into one row each; <em>Details</em> opens them.']) ?>

<?= shot('chat-permission', 'A permission card asking to run php artisan migrate:fresh --seed, with Allow, Always allow and Deny buttons, the preview of the branch on the right', ['caption' => '<strong>Approve what matters.</strong> Implementation starts on a branch. Tests, linters and the asset build run on their own; before wiping the workspace database, Claude asks. <em>Allow</em> lets it run once, <em>Always allow</em> for good on this project; the preview on the right shows the new filter on her own branch.']) ?>

<?= shot('chat-changes', 'The Git tab showing the branch, modified files and the diff', ['caption' => '<strong>See the change.</strong> The <em>Git</em> tab reads the working tree of the workspace: branch, files, diff. Its <em>History</em> and <em>Branches</em> views show the commit graph; the <em>Files</em> tab opens the same files in an editor.']) ?>

<p>When the story is reviewed and merged on the deploy branch, the git host calls Studio's webhook and the project site at
  <code>shop-acme.&lt;domain&gt;</code> pulls, builds and migrates. Its Larapilot dashboard at <code>/larapilot</code> (Partitura's at <code>/partitura</code>)
  shows the backlog as it is now, to the people of the project once they are logged in to Studio.</p>

<h3>What happened underneath</h3>
<div class="flow">
  <div class="flow-label">One message</div>
  <div class="flow-row"><code>browser</code><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>Studio</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code class="cmd-primary">bridge</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>claude -p --output-format stream-json</code></span></div>
  <p class="flow-note">Studio records the message, marks the conversation as working, and hands the text to the
    bridge of that workspace together with the address and token to call back. The bridge writes one line on the
    agent's stdin.</p>
  <div class="flow-label">Every event</div>
  <div class="flow-row"><code>claude</code><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code class="cmd-primary">bridge</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>POST /api/bridge/events</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>Reverb</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>browser</code></span></div>
  <p class="flow-note">Text, tool calls, results and permission questions come back as small batches. Studio
    stores them and broadcasts them to the open chat: the text as it is typed grows in the browser, a stored event
    asks the page for one refresh. Without a websocket the page polls instead.</p>
</div>

<h3 id="the-conversation">The conversation</h3>
<p>What Maria and Claude said to each other, as the chat showed it:</p>
<div class="chat-replay" data-replay>
  <p class="msg user"><span class="who">Maria</span>The client wants to filter orders by date range in the back office. Can we have it by Friday?</p>
  <p class="msg agent"><span class="who">Claude</span>Yes. There is no story for this yet, so I'm adding it as a product request and planning it. <em>US-014 · Date range filter on the orders list.</em> Two tasks, half a day.</p>
  <p class="msg user"><span class="who">Maria</span>Perfect, go ahead.</p>
  <p class="msg agent"><span class="who">Claude</span>Working on <code>feature/US-014-date-filter</code>. Before resetting the workspace database with the demo orders I'm asking you: <code>php artisan migrate:fresh --seed</code><span class="choices"><span>Allow</span><span>Always allow</span><span>Deny</span></span></p>
</div>
<?php },
];
