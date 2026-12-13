<?php

$month = static fn (float $hour, string $currency = '€'): string => '≈&nbsp;'.$currency.number_format(round($hour * 730), 0, '.', ',');
$a = static fn (string $url, string $text): string => '<a href="'.e($url).'" rel="noopener">'.$text.'</a>';

return [
    'path' => '/docs/hardware/',
    'title' => 'Hardware for your own models: rent or buy, with December 2026 prices',
    'nav' => 'Hardware: rent or buy',
    'h1' => 'The machine under your models: rent it or buy it',
    'description' => 'Which GPU runs which coding model, what a GPU server costs to rent in Italy, Europe and worldwide, what to buy for the office, and the reference prices of December 2026 with their sources.',
    'lead' => 'An AI agent of your own needs a <strong>GPU</strong> somewhere. This page says how much of one, where to rent it by the month or by the hour, what to buy when it should sit in your office, and what each cost in <strong>December 2026</strong>, with the source of every price. The GPU does not have to be in the server Studio runs on: Studio can <a href="/docs/local-inference/#local-remote">ask a model server elsewhere</a>, so a small VPS and a GPU machine next to it are a complete setup.',
    'og' => ['title' => 'Hardware: rent or buy', 'kicker' => 'Docs · Set up'],
    'body' => function () use ($month, $a) { ?>

<?= callout('<strong>Prices move every week.</strong> Memory has been short all year, and a graphics card is mostly memory: what follows was read between 6 and 13 December 2026, before VAT unless said otherwise. Take it as a reference, and open the source before you order. None of these machines was tried by us with Studio: the tables say what they are and what they cost, not how they behaved.', 'warn') ?>

<h2 id="hw-need">What an agent needs</h2>
<div class="defs">
  <dl><dt>A GPU, not a processor</dt><dd>Before it reads your message an agent reads its own instructions and tools:
    thousands of words. On a GPU that is a second or two. On the processor of a VPS it is minutes, for every
    conversation, and the answers after it are slow too. A server with no GPU is fine for the editor's code
    completion, for commit messages and for the day nothing else answers. It is not where a team works all day.</dd></dl>
  <dl><dt>GPU memory decides the model</dt><dd>A model and its context must fit in the card's memory, or half of it
    runs on the processor at a fraction of the speed. The <a href="/docs/local-inference/#local-models">list of
    models</a> says what each takes; in short:</dd></dl>
</div>
<?= table(['GPU memory', 'What runs well', 'For'], [
    ['16&nbsp;GB', '<code>gpt-oss:20b</code>', 'Everyday fixes and reviews, one person at a time'],
    ['24&nbsp;GB', '<code>qwen3-coder:30b</code>, <code>qwen3.8:27b</code>', 'The first size that feels like an agent: multi-step tasks on a real repository'],
    ['32&nbsp;GB', 'The same, with a longer context', 'Long sessions, large files'],
    ['48&nbsp;GB', '<code>qwen4:35b-a3b</code>', 'The newest open models for agents'],
    ['96&nbsp;GB and more', '<code>gpt-oss:120b</code>, <code>devstral-2:123b</code>', 'A team on one server'],
]) ?>
<div class="defs">
  <dl><dt>NVIDIA, if Studio should size it for you</dt><dd><em>Administration → Local inference</em> reads the GPU with
    <code>nvidia-smi</code> and marks each model with how it would run on that server. Ollama also runs on AMD and
    Intel cards and on Apple silicon: the models work, the page just cannot tell you which one fits.</dd></dl>
  <dl><dt>Where the machine is, is where your code is read</dt><dd>That is the point of running the model yourself. A
    provider with its seat and its data centre in the EU keeps the whole chain under the GDPR; a machine in your
    office keeps it in the room.</dd></dl>
</div>

<h3 id="hw-shapes">Two ways to put it together</h3>
<div class="defs">
  <dl><dt>One server for everything</dt><dd>Studio and the models on the same GPU server. The installer's sixth question
    (or <em>Administration → Local inference → Install</em>) puts Ollama on it, bound to the loopback. One machine,
    one bill, nothing travels.</dd></dl>
  <dl><dt>Studio here, the models there</dt><dd>Studio stays on the VPS it already has, and asks a
    <a href="/docs/local-inference/#local-remote">model server elsewhere</a>: an address and a token. The GPU
    machine can be rented by the hour and switched off at night, sit in the office, or be shared by several
    Studios. Production does not move either: your sites stay on their own servers, deployed with
    <a href="/docs/cipi/">Cipi</a> as before.</dd></dl>
</div>
<?= shot('local-inference-models', 'Administration → Local inference: the list of models for coding, each marked with how it would run on this server', ['caption' => '<strong>The page sizes it for you.</strong> On an NVIDIA server every model says how it would run <em>there</em>: on the GPU, slowly on the processor, or not at all. One is suggested.']) ?>

<h2 id="hw-rent">Rent</h2>
<p>A server with root and a public address, on which Studio or Ollama installs as on any Ubuntu. One GPU, on demand,
  no commitment unless said. The month is 730 hours of the hourly price.</p>

<h3 id="hw-rent-eu">Italy and Europe</h3>
<?= table(['Provider', 'Where', 'GPU', 'With', 'Price', 'A month', 'Source'], [
    ['<strong>Hetzner</strong> GEX45', 'Finland', 'RTX PRO 4000 Blackwell, 24&nbsp;GB', 'Core i5-13500, 64&nbsp;GB, dedicated', '€214 a month, €209 once', '€214', $a('https://www.hetzner.com/pressroom/hetzner-expands-its-gpu-portfolio-with-the-gex45/', 'Hetzner')],
    ['<strong>Seeweb</strong> Cloud Server GPU', 'Italy (Frosinone, Milan)', 'L4, 24&nbsp;GB', '4 cores, 32&nbsp;GB', '€0.38 an hour; €0.32 with a year', $month(0.38), $a('https://www.seeweb.it/prodotti/cloud-server-gpu', 'Seeweb')],
    ['', '', 'RTX A6000, 48&nbsp;GB', '8 cores, 32&nbsp;GB', '€0.74 an hour', $month(0.74), ''],
    ['', '', 'L40S, 48&nbsp;GB', '8 cores, 32&nbsp;GB', '€0.85 an hour', $month(0.85), ''],
    ['', '', 'RTX PRO 6000, 96&nbsp;GB', '16 cores, 128&nbsp;GB', '€1.25 an hour', $month(1.25), ''],
    ['<strong>Scaleway</strong> L4-1-24G', 'France (Paris)', 'L4, 24&nbsp;GB', '8 vCPU, 48&nbsp;GB', '€0.79 an hour', $month(0.79), $a('https://www.scaleway.com/en/pricing/gpu/', 'Scaleway')],
    ['<strong>OVHcloud</strong> l4-90', 'France (Gravelines)', 'L4, 24&nbsp;GB', '22 vCPU, 90&nbsp;GB', '€0.75 an hour (read 1 October)', $month(0.75), $a('https://cloudgpuprices.com/vendors/ovhcloud', 'cloudgpuprices.com')],
    ['', '', 'L40S, 48&nbsp;GB', '15 vCPU, 90&nbsp;GB', '€1.40 an hour', $month(1.40), ''],
    ['<strong>IONOS</strong> AP2-10', 'Germany', 'A10, 24&nbsp;GB', 'EPYC 7313P, 128&nbsp;GB, dedicated', '$1.10 an hour, $794 a month at most (US list)', '$794', $a('https://www.ionos-cloud.com/servers/gpu-server', 'IONOS')],
    ['<strong>Verda</strong> (DataCrunch)', 'Finland', 'RTX A6000, 48&nbsp;GB', '10 vCPU, 60&nbsp;GB', '$0.92 an hour (19 November)', $month(0.92, '$'), $a('https://gpurentalprices.com/gpus', 'gpurentalprices.com')],
]) ?>
<p><strong>Aruba Cloud</strong> (Bergamo) lists <em>GPU on Demand</em> at €529.90 a month for an RTX 4080 Super and
  €1,979.90 for an L40S, plus VAT (<?= $a('https://www.aruba.it/en/cloud-price-list.aspx', 'price list') ?>): those
  are GPUs added to a Kubernetes cluster of theirs, not a server to install on, so they are not in the table.</p>

<h3 id="hw-rent-world">Worldwide</h3>
<?= table(['Provider', 'GPU', 'With', 'Price', 'A month', 'Source'], [
    ['<strong>DigitalOcean</strong> GPU Droplet', 'RTX 4000 Ada, 20&nbsp;GB', '8 vCPU, 32&nbsp;GB', '$0.76 an hour', $month(0.76, '$'), $a('https://docs.digitalocean.com/products/droplets/details/pricing/', 'DigitalOcean')],
    ['', 'RTX 6000 Ada or L40S, 48&nbsp;GB', '8 vCPU, 64&nbsp;GB', '$1.57 an hour', $month(1.57, '$'), ''],
    ['<strong>Vultr</strong> Cloud GPU', 'A16, 16&nbsp;GB', '6 vCPU, 60&nbsp;GB', '$0.471 an hour', $month(0.471, '$'), $a('https://www.vultr.com/pricing/', 'Vultr')],
    ['', 'L40S, 48&nbsp;GB', '16 vCPU, 180&nbsp;GB', '$1.671 an hour', $month(1.671, '$'), ''],
    ['<strong>Hyperstack</strong>', 'RTX A6000, 48&nbsp;GB', '', '$0.50 an hour (19 November)', $month(0.50, '$'), $a('https://gpurentalprices.com/gpus', 'gpurentalprices.com')],
    ['<strong>Lambda</strong>', 'RTX A6000, 48&nbsp;GB', '', '$1.09 an hour', $month(1.09, '$'), $a('https://flopper.io/providers/lambda-labs', 'flopper.io')],
    ['', 'A10, 24&nbsp;GB', '30 vCPU, 200&nbsp;GB', '$1.29 an hour', $month(1.29, '$'), ''],
    ['<strong>Google Cloud</strong> g2-standard-4', 'L4, 24&nbsp;GB', '4 vCPU, 16&nbsp;GB', '$0.707 an hour (Iowa)', $month(0.707, '$'), $a('https://massivegrid.com/gpu-cloud-alternative/', 'massivegrid.com')],
    ['<strong>AWS</strong> g6.xlarge', 'L4, 24&nbsp;GB', '4 vCPU, 16&nbsp;GB', '$0.805 an hour (N. Virginia)', $month(0.805, '$'), ''],
    ['<strong>Azure</strong> NV36ads A10 v5', 'A10, 24&nbsp;GB', '36 vCPU', '$3.20 an hour (East US)', $month(3.20, '$'), ''],
]) ?>

<h3 id="hw-rent-hour">By the hour, to try a model</h3>
<p>GPU marketplaces rent a container with a card in it, by the second. Studio does not install there (there is no
  server to be root on), but an Ollama does, and Studio can <a href="/docs/local-inference/#local-remote">use it as its
  model server</a> for an afternoon: the cheapest way to learn which model your team is happy with before paying for
  a month or a machine.</p>
<?= table(['Marketplace', '24&nbsp;GB', '32&nbsp;GB', 'Read on', 'Source'], [
    ['<strong>RunPod</strong> Secure Cloud', 'RTX A5000 $0.27, RTX 3090 $0.50, RTX 4090 $0.89 an hour', 'RTX 5090 $1.39', '10 December', $a('https://aliteq.com/runpod-review', 'aliteq.com')],
    ['<strong>Vast.ai</strong> on demand', 'RTX 3090 from $0.12, usually $0.20; RTX 4090 usually $0.47', 'RTX 5090 from $0.59, usually $0.67', '10 December', $a('https://aliteq.com/rent-vs-buy-gpu-ai-cloud-vs-local', 'aliteq.com')],
]) ?>

<h3 id="hw-rent-pick">What we would rent</h3>
<div class="defs">
  <dl><dt>To start</dt><dd><strong>Hetzner GEX45</strong>: 24&nbsp;GB for a flat €214 a month in the EU, with a
    workstation card rather than an L4, the low-power data-centre card that holds the same models and answers more slowly. The
    first month is €423 with the setup. One server for Studio and its models.</dd></dl>
  <dl><dt>With the data in Italy</dt><dd><strong>Seeweb</strong>, by the hour: an L4 for a working day costs about €3,
    and the 48&nbsp;GB RTX A6000 about €540 for a month left on.</dd></dl>
  <dl><dt>Only when someone works</dt><dd>A cloud GPU switched on in the morning and off at night, as the
    <a href="/docs/local-inference/#local-remote">model server elsewhere</a> of a Studio that stays on its VPS:
    nine hours, twenty-two days, is 198 hours, a quarter of the month.</dd></dl>
</div>

<h2 id="hw-buy">Buy</h2>
<?= callout('<strong>A bad year to buy a card.</strong> TechSpot’s November survey found the RTX 5060 Ti 16&nbsp;GB at $790 in the United States against a list price of $429, 84% above it, after the largest rise of any GeForce card this year ('.$a('https://www.techspot.com/article/3192-gpu-pricing-q4-2026/', 'TechSpot').'). TrendForce expected memory contracts to rise again in the last quarter and graphics memory with them ('.$a('https://gpuwerk.com/blog/gpu-memory-shortage-2026/', 'the figures, collected').'). Waiting is not expected to help soon, so rent a month first: it tells you which size you need before you pay for it.', 'warn') ?>

<?= table(['What', 'GPU memory', 'Italy', 'Europe', 'United States', 'Good for'], [
    ['<strong>RTX 5060 Ti 16&nbsp;GB</strong>, the card', '16&nbsp;GB', 'From about €530, most offers €790 to €900 (Trovaprezzi)', '€895 to €1,072 for two common models ('.$a('https://geizhals.de/gigabyte-geforce-rtx-5060-ti-gaming-oc-16g-gv-n506tgaming-oc-16gd-a3472302.html', 'Geizhals').', late October)', '$770 to $830 ('.$a('https://rtx.live/gpus/geforce-rtx-5060-ti-16gb', 'rtx.live').')', '<code>gpt-oss:20b</code>. Two of them in one PC make 32&nbsp;GB'],
    ['A PC built around one', '16&nbsp;GB', '€3,278.99 with VAT, Ryzen 7 9700X and 32&nbsp;GB ('.$a('https://syspack.com/ai-agent-computer/55350-Ai-Agent-Computer-Ryzen-7-9700X-32GB-SSD-1TB-RTX-5060-Ti-16GB.html', 'Syspack').'); from €2,569 without Windows elsewhere', '', '', 'The same, ready to switch on'],
    ['<strong>RTX 3090</strong>, used', '24&nbsp;GB', '€1,260 to €2,150 (eBay.it)', '', 'From $1,650', '<code>qwen3-coder:30b</code> at the lowest price, with no warranty'],
    ['<strong>RTX PRO 4000 Blackwell</strong>', '24&nbsp;GB', '', 'From €2,499 ('.$a('https://www.pricesquirrel.com/gpus/nvidia-rtx-pro-4000-blackwell-24gb-bulk', 'pricesquirrel.com').'); €2,860 with VAT in Germany ('.$a('https://www.grafikkarten.com/en/NVIDIA-RTX-PRO-4000-Blackwell-24GB-PCIe-5.0-x16-Bulk/A18684', 'grafikkarten.com').')', '$2,800 to $2,950 ('.$a('https://computingforgeeks.com/rtx-pro-4000-vs-rtx-pro-5000-blackwell-local-ai-benchmarks/', 'computingforgeeks.com').')', 'The card of the Hetzner server, new, one slot'],
    ['<strong>RTX 5090</strong>', '32&nbsp;GB', 'From €6,975 (idealo.it, 6 December)', '', 'About $6,500 to $7,500', 'Nothing here: eight times the price of a 5060 Ti, or more, for twice its memory'],
    ['<strong>RTX PRO 5000 Blackwell</strong>', '48&nbsp;GB', '', '€7,590 ('.$a('https://www.zstore.be/products/nvidia-rtx-pro-5000-blackwell-48gb-graphics', 'zstore.be').')', '$7,600 to $8,000', '<code>qwen4:35b-a3b</code> on one card'],
    ['<strong>Ryzen AI Max+ 395</strong> mini PC', '64 or 128&nbsp;GB, shared', '', 'GMKtec EVO-X2 with 64&nbsp;GB €2,049.99 ('.$a('https://de.gmktec.com/en/products/gmktec-evo-x2-amd-ryzen%E2%84%A2-ai-max-395-mini-pc-1', 'GMKtec').')', 'Framework Desktop $1,959 with 64&nbsp;GB, $3,449 with 128&nbsp;GB ('.$a('https://computingforgeeks.com/ryzen-ai-max-395-mini-pc-comparison/', 'computingforgeeks.com').')', 'Large models at a moderate pace, as a model server elsewhere: no NVIDIA card for the page to read'],
    ['<strong>Mac mini</strong> M5 Pro, <strong>Mac Studio</strong> M5 Max', '64&nbsp;GB, 128&nbsp;GB, shared', 'Mac mini with 64&nbsp;GB €3,129 ('.$a('https://www.macitynet.it/mac-mini-m6-o-m5-pro-tutti-i-prezzi-di-ram-e-ssd-e-le-configurazioni-piu-convenienti/', 'macitynet.it').'); Mac Studio with 128&nbsp;GB €5,909 (Apple)', '', 'Mac mini with 64&nbsp;GB $2,699; Mac Studio with 128&nbsp;GB $5,099', 'A silent model server for the office. Studio itself needs Ubuntu'],
]) ?>

<h3 id="hw-buy-pick">What we would buy</h3>
<div class="defs">
  <dl><dt>For Studio and its models in one box</dt><dd>A PC with <strong>two RTX 5060 Ti 16&nbsp;GB</strong>: 32&nbsp;GB
    of NVIDIA memory for about the price of one used 24&nbsp;GB card, new and under warranty. Ask for a board with
    two slots at eight lanes each and no Windows: Studio installs on Ubuntu. Ollama spreads a model over both cards.</dd></dl>
  <dl><dt>On a budget</dt><dd>One used <strong>RTX 3090</strong> in a PC you already have.</dd></dl>
  <dl><dt>For the office, quiet</dt><dd>A <strong>Mac mini with 64&nbsp;GB</strong> or a Ryzen AI Max+ mini PC running
    Ollama, as the model server of a Studio that stays on its VPS.</dd></dl>
  <dl><dt>Not</dt><dd>A PC with a single 16&nbsp;GB card if you want <code>qwen3-coder:30b</code> (it will not fit),
    an RTX 5090 at this year's price, a server with no GPU.</dd></dl>
</div>
<p><strong>Rent or buy?</strong> A €3,000 PC against €214 a month of rented GPU pays for itself in fourteen months,
  before electricity: at €0.30 a kWh, a machine that averages 150&nbsp;W costs about €33 a month to keep on. Under a
  year of use, rent.</p>

<h2 id="hw-who">By who you are</h2>
<div class="defs">
  <dl><dt>Developers</dt><dd>Rent by the hour first. The model you like on a €0.27 hour is the one to buy memory for.</dd></dl>
  <dl><dt>Agencies</dt><dd>One 24&nbsp;GB server in the EU, flat price: every person on the team gets the Local model
    with nothing to connect, and the answer to a client's “where does our code go?” is one address.</dd></dl>
  <dl><dt>Hosting providers</dt><dd>A GPU plan with Studio preinstalled (<code>STUDIO_INFERENCE=yes</code>), or one
    model server behind a token for many customers' Studios.</dd></dl>
  <dl><dt>Sysadmins</dt><dd>The office machine with Ollama on a private network or behind a reverse proxy that checks
    the token: Studio needs its address and nothing installed on it.</dd></dl>
</div>

<h2 id="hw-sources">Where the prices come from</h2>
<p>Read between 6 and 13 December 2026. Providers' own pages where they publish a price; a price tracker, named in
  the table, where they do not or where the page was not readable. Card prices are the lowest offers of the day on
  the comparison sites named, which is not what every shop asks. Prices in dollars are United States list prices
  before sales tax; European ones are before VAT unless said. Trovaprezzi, idealo.it and eBay.it were read as
  search results and are named without a link.</p>
    <?php },
];
