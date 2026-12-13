<?php

/*
|--------------------------------------------------------------------------
| Local inference
|--------------------------------------------------------------------------
| Open models this server runs itself, for the "local" agent: conversations
| with no account anywhere, when a team wants to depend on nobody or a
| provider is down. The runtime is Ollama (a systemd service on the loopback),
| installed from Administration → Local inference or by the installer; the
| agent is Codex's open-source harness pointed at it (bridge/src/codex.js).
*/

return [

    // Where the runtime answers. The installer and the page put it on this server; another
    // Ollama (a GPU machine of yours) works the same when this names it.
    'url' => rtrim((string) env('STUDIO_INFERENCE_URL', 'http://127.0.0.1:11434'), '/'),

    // The token that address asks for, when it is a server elsewhere behind one. Administration →
    // Local inference sets both from the page, and what is set there comes first.
    'token' => env('STUDIO_INFERENCE_TOKEN'),

    // What the root helper's install and downloads last wrote (studio-admin inference-*).
    'state' => env('STUDIO_INFERENCE_STATE', '/var/lib/studio-inference/state.json'),

    // Seconds Studio waits for the runtime's API (a list of models, a removal).
    'timeout' => (int) env('STUDIO_INFERENCE_TIMEOUT', 5),

    /*
    | The service's settings and their defaults (Administration → Local inference).
    |  context_length  tokens of context every model is loaded with. A coding agent needs room for
    |                  its own instructions, the files it reads and the commands it runs: 64k is the
    |                  least Ollama recommends for one; memory grows with it.
    |  keep_alive      how long a model stays in memory after its last answer (loading takes a while).
    |  parallel        conversations one model answers at once; each takes its own context's memory.
    |  compact_cache   keeps the context in 8-bit (about half the memory, a very small loss).
    */
    'defaults' => [
        'context_length' => 65536,
        'keep_alive' => '30m',
        'parallel' => 1,
        'compact_cache' => true,
    ],

    'context_lengths' => [
        32768 => '32k — the least a coding agent works with; for servers short on memory',
        65536 => '64k — recommended',
        131072 => '128k — long sessions and large files; about twice the context memory',
        262144 => '256k — only with memory to spare',
    ],

    // Seconds the editor waits for a completion before it gives up on that keystroke.
    'completion_timeout' => (int) env('STUDIO_INFERENCE_COMPLETION_TIMEOUT', 12),

    'keep_alives' => [
        '5m' => '5 minutes',
        '30m' => '30 minutes',
        '2h' => '2 hours',
        '-1' => 'Always in memory',
    ],

    /*
    |--------------------------------------------------------------------------
    | Hardware tiers
    |--------------------------------------------------------------------------
    | From a small VPS to a GPU server. A model belongs to the smallest tier that
    | runs it well; the page marks what fits this server.
    */
    'tiers' => [
        'small' => ['label' => 'Small VPS', 'hardware' => '4–8 vCPU · 8–16 GB RAM · no GPU'],
        'medium' => ['label' => 'Large VPS or a 16 GB GPU', 'hardware' => '8–16 vCPU · 24–32 GB RAM, or a 16 GB GPU (RTX 4060 Ti 16 GB, RTX 5070 Ti, T4)'],
        'large' => ['label' => 'One 24 GB GPU', 'hardware' => 'RTX 3090 / 4090, L4, A5000 (24 GB), or 16+ vCPU · 32–48 GB RAM for the MoE models'],
        'xl' => ['label' => 'One 48 GB GPU', 'hardware' => 'A6000, L40S, 2 × 24 GB (48 GB), or 64 GB RAM for the MoE models'],
        'xxl' => ['label' => 'GPU server', 'hardware' => '80 GB and more: A100 / H100 80 GB, or several GPUs'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    | Open-weight models from known labs that call tools reliably, which is what
    | an agent is made of. Each is a tag of the Ollama library, with what its page
    | there says (download size, context) and what it takes to run:
    |
    |  ram_gb   memory of a server without a GPU: the weights, the context and the system
    |  vram_gb  GPU memory to keep it wholly on the GPU (the fast way), at the default context
    |  cpu      without a GPU: "good" (a small model, or a mixture of experts that computes
    |           a few billion parameters per token), "slow" (it answers, a turn takes minutes),
    |           "no" (not worth waiting for)
    |  rank     which one Studio suggests among those of a tier that fit the same way
    |
    | Sizes are the default 4-bit builds, checked on ollama.com in December 2026. An
    | administrator can also install any other tag by name.
    */
    'catalog' => [
        [
            'id' => 'qwen3.5:4b',
            'rank' => 1,
            'name' => 'Qwen 3.5 4B',
            'by' => 'Alibaba',
            'license' => null,
            'tier' => 'small',
            'download_gb' => 3.4,
            'context' => 262144,
            'ram_gb' => 8,
            'vram_gb' => 6,
            'cpu' => 'good',
            'for' => 'The smallest that still uses tools: explanations, small edits, commit messages. Not for long tasks.',
        ],
        [
            'id' => 'qwen3.5:9b',
            'rank' => 3,
            'name' => 'Qwen 3.5 9B',
            'by' => 'Alibaba',
            'license' => null,
            'tier' => 'small',
            'download_gb' => 6.6,
            'context' => 262144,
            'ram_gb' => 16,
            'vram_gb' => 12,
            'cpu' => 'good',
            'for' => 'The safe choice for a 16 GB server: everyday fixes and reviews, one file at a time.',
        ],
        [
            'id' => 'mimo-v2.6:9b',
            'rank' => 2,
            'name' => 'MiMo v2.6 9B',
            'by' => 'Xiaomi',
            'license' => null,
            'tier' => 'small',
            'download_gb' => 6.6,
            'context' => 262144,
            'ram_gb' => 16,
            'vram_gb' => 12,
            'cpu' => 'good',
            'for' => 'Same size, trained for code and agent workflows: worth trying next to Qwen 3.5 9B.',
        ],
        [
            'id' => 'gpt-oss:20b',
            'rank' => 2,
            'name' => 'gpt-oss 20B',
            'by' => 'OpenAI',
            'license' => 'Apache 2.0',
            'tier' => 'medium',
            'download_gb' => 14,
            'context' => 131072,
            'ram_gb' => 24,
            'vram_gb' => 16,
            'cpu' => 'good',
            'for' => 'Codex’s own default open model: dependable tool calls and reasoning effort; a mixture of experts, so a large VPS runs it without a GPU.',
        ],
        [
            'id' => 'devstral-small-2:24b',
            'rank' => 3,
            'name' => 'Devstral Small 2 24B',
            'by' => 'Mistral AI',
            'license' => 'Apache 2.0',
            'tier' => 'medium',
            'download_gb' => 15,
            'context' => 393216,
            'ram_gb' => 32,
            'vram_gb' => 24,
            'cpu' => 'slow',
            'for' => 'Built for coding agents: explores a repository and edits several files (65.8% on SWE-bench Verified, per its card). Reads screenshots. Wants a GPU.',
        ],
        [
            'id' => 'qwen3-coder:30b',
            'rank' => 2,
            'name' => 'Qwen3 Coder 30B',
            'by' => 'Alibaba',
            'license' => 'Apache 2.0',
            'tier' => 'large',
            'download_gb' => 19,
            'context' => 262144,
            'ram_gb' => 32,
            'vram_gb' => 24,
            'cpu' => 'good',
            'for' => 'The coding specialist for agentic work. 30B with 3.3B active per token: fast on a 24 GB GPU and the best choice for a 32 GB server without one.',
        ],
        [
            'id' => 'qwen3.8:27b',
            'rank' => 3,
            'name' => 'Qwen 3.8 27B',
            'by' => 'Alibaba',
            'license' => 'Apache 2.0',
            'tier' => 'large',
            'download_gb' => 18,
            'context' => 262144,
            'ram_gb' => 32,
            'vram_gb' => 24,
            'cpu' => 'slow',
            'for' => 'The strongest all-rounder on one 24 GB GPU: long multi-step tasks, thinking, screenshots.',
        ],
        [
            'id' => 'muse-glimmer:30b',
            'rank' => 1,
            'name' => 'Muse Glimmer 30B',
            'by' => 'Meta',
            'license' => 'Apache 2.0',
            'tier' => 'large',
            'download_gb' => 18,
            'context' => 131072,
            'ram_gb' => 32,
            'vram_gb' => 24,
            'cpu' => 'slow',
            'for' => 'Tuned for tool use, long tasks and recovering from failures, on a single GPU.',
        ],
        [
            'id' => 'qwen4:35b-a3b',
            'rank' => 1,
            'name' => 'Qwen 4 35B',
            'by' => 'Alibaba',
            'license' => null,
            'tier' => 'xl',
            'download_gb' => 37,
            'context' => 1048576,
            'ram_gb' => 64,
            'vram_gb' => 48,
            'cpu' => 'good',
            'for' => 'Alibaba’s newest open model for coding and agents, with 3B active per token: a 48 GB GPU, or a 64 GB server without one.',
        ],
        [
            'id' => 'gpt-oss:120b',
            'rank' => 1,
            'name' => 'gpt-oss 120B',
            'by' => 'OpenAI',
            'license' => 'Apache 2.0',
            'tier' => 'xxl',
            'download_gb' => 65,
            'context' => 131072,
            'ram_gb' => 96,
            'vram_gb' => 80,
            'cpu' => 'slow',
            'for' => 'The large gpt-oss: deeper reasoning on hard problems, on one 80 GB GPU.',
        ],
        [
            'id' => 'devstral-2:123b',
            'rank' => 2,
            'name' => 'Devstral 2 123B',
            'by' => 'Mistral AI',
            'license' => null,
            'tier' => 'xxl',
            'download_gb' => 75,
            'context' => 262144,
            'ram_gb' => 128,
            'vram_gb' => 96,
            'cpu' => 'no',
            'for' => 'Mistral’s full coding-agent model (72.2% on SWE-bench Verified, per its card): two 48 GB GPUs or more.',
        ],
        [
            'id' => 'qwen3-coder:480b',
            'rank' => 3,
            'name' => 'Qwen3 Coder 480B',
            'by' => 'Alibaba',
            'license' => 'Apache 2.0',
            'tier' => 'xxl',
            'download_gb' => 290,
            'context' => 262144,
            'ram_gb' => 384,
            'vram_gb' => 320,
            'cpu' => 'no',
            'for' => 'The flagship: its page asks for 250 GB of memory at the least. A multi-GPU server, for a team that runs everything in house.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Code completion
    |--------------------------------------------------------------------------
    | Small models trained to fill in the middle of a file, for the grey text the
    | editor of the Files tab suggests while one types. They answer in a fraction
    | of the time an agent's model would, also on a processor alone, and stay
    | next to the conversations' model in memory.
    */
    'completion' => [
        [
            'id' => 'qwen2.5-coder:1.5b',
            'name' => 'Qwen2.5 Coder 1.5B',
            'by' => 'Alibaba',
            'license' => 'Apache 2.0',
            'download_gb' => 1.0,
            'ram_gb' => 2,
            'for' => 'Any server, without a GPU too: completions in well under a second on a few cores.',
        ],
        [
            'id' => 'qwen2.5-coder:7b',
            'name' => 'Qwen2.5 Coder 7B',
            'by' => 'Alibaba',
            'license' => 'Apache 2.0',
            'download_gb' => 4.7,
            'ram_gb' => 6,
            'for' => 'Better suggestions, whole blocks at a time: for a server with a GPU, where it stays quick.',
        ],
    ],

];
