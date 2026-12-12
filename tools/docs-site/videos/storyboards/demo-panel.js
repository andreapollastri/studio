/* Product demo: the real app, from a request to a pull request */
bootDemo({
  "kicker": "Demo · Web app",
  "title": "From a request to a pull request",
  "sub": "The real app, on the demo agency: about a minute.",
  "cta": "studio.web.ap.it/docs/quickstart",
  "points": ["Plain words in, a pull request out", "Approvals before anything risky", "A role per project, the infrastructure attached"],
  "chapters": [
    { "clip": "ask", "label": "Ask in plain words", "sub": "A request becomes a story with a plan", "short": "Ask", "pick": [1, 2, 3, 5],
      "caps": ["Maria opens Shop Acme: her own workspace, a clone of the repository.", "“The client wants to filter orders by date range. By Friday?”", "The agent reads the backlog, writes story US-014 and plans it.", "On the right, the preview of her own branch: the filter is already there."] },
    { "clip": "approve", "label": "Approve what matters", "sub": "The agent asks before anything risky", "short": "Approve", "pick": [1, 2, 4],
      "caps": ["Before wiping the workspace database, the agent asks.", "Allow once, always on this project, or deny.", "How much it may do before asking: ask first, edits allowed, autopilot, plan only."] },
    { "clip": "review", "label": "See the change", "sub": "The diff before anything ships", "short": "Review", "pick": [1, 2, 3],
      "caps": ["Three files changed, with the lines each adds and removes.", "The diff, before anything ships.", "Commit, push, and open the pull request."] },
    { "clip": "roles", "label": "A role per project", "sub": "PM here, developer there", "short": "Roles", "pick": [0, 3, 4],
      "caps": ["Luca develops four projects and is the PM of a fifth.", "Client, developer or PM: the role belongs to the project.", "A client follows the site, not the code."] },
    { "clip": "infrastructure", "label": "The infrastructure, attached", "sub": "Cipi, Boogle, Hackly, Johnny…", "short": "Infrastructure", "pick": [0, 3, 4],
      "caps": ["Connectors: AWS, DigitalOcean, Hetzner, Cloudflare, Cipi, Boogle, Hackly, Johnny.", "The Cipi app, the Boogle project, the bucket and the zone, as cards of the project.", "Deploy, roll back, logs, .env: only the actions handed to each role."] }
  ]
});
