<?php /** @var string $base, $scopes, $events, $retry, $samples, $signatureExample */ ?>
<article class="docs">
  <p class="muted small"><a href="/dashboard">Dashboard</a> · API &amp; webhooks</p>
  <h1>BizPage API &amp; webhooks</h1>
  <p class="lead">Read your business data, send enquiries from your own systems, and receive signed webhooks when something happens. Available on the Business plan. Create keys and webhooks from <em>Dashboard → your business → API &amp; webhooks</em>.</p>

  <section id="auth">
    <h2>Authentication</h2>
    <p>Every request uses a per-business API key sent as a bearer token. Keys look like <code>bzk_xxxxxxxx_…</code>, are shown once when created, and can be revoked at any time.</p>
    <pre><code>curl -H "Authorization: Bearer bzk_xxxxxxxx_…" <?= e($base) ?>/site</code></pre>
    <p>Only published businesses are served. Each key carries explicit permissions:</p>
    <table class="tbl small">
      <thead><tr><th>Permission</th><th>Grants</th></tr></thead>
      <tbody><?php foreach ($scopes as $code => $label): ?><tr><td><code><?= e($code) ?></code></td><td><?= e($label) ?></td></tr><?php endforeach; ?></tbody>
    </table>
    <p class="fine">Rate limit: 120 requests per minute per key (HTTP 429 with <code>Retry-After</code> when exceeded).</p>
  </section>

  <section id="endpoints">
    <h2>Endpoints</h2>
    <table class="tbl small">
      <thead><tr><th>Method &amp; path</th><th>Permission</th><th>Description</th></tr></thead>
      <tbody>
        <tr><td><code>GET /v1/site</code></td><td>read:site</td><td>Name, tagline, description, URL, currency, category</td></tr>
        <tr><td><code>GET /v1/hours</code></td><td>read:site</td><td>Weekly opening hours (ISO weekday, 1 = Monday)</td></tr>
        <tr><td><code>GET /v1/catalog</code></td><td>read:catalog</td><td>Active menu / catalogue items (paginated)</td></tr>
        <tr><td><code>GET /v1/events</code></td><td>read:events</td><td>Upcoming and live events with computed status</td></tr>
        <tr><td><code>GET /v1/reviews</code></td><td>read:reviews</td><td>Approved reviews only (paginated)</td></tr>
        <tr><td><code>POST /v1/leads</code></td><td>write:leads</td><td>Create an enquiry. JSON body: <code>name</code>, <code>phone</code> or <code>email</code>, optional <code>message</code></td></tr>
        <tr><td><code>POST /v1/hooks</code></td><td>webhooks:manage</td><td>Subscribe (Zapier / Make). Body: <code>target_url</code>, <code>event</code></td></tr>
        <tr><td><code>POST /v1/hooks/{id}/unsubscribe</code></td><td>webhooks:manage</td><td>Remove a subscription</td></tr>
        <tr><td><code>GET /v1/hooks/samples?event=…</code></td><td>webhooks:manage</td><td>Example payload for an event</td></tr>
      </tbody>
    </table>
    <h3>Pagination</h3>
    <p>List endpoints accept <code>?page=</code> (from 1) and <code>?per_page=</code> (max 100). Responses include <code>page</code>, <code>per_page</code> and <code>has_more</code>.</p>
    <h3>Example response</h3>
    <pre><code>{
  "data": [
    { "id": 12, "title": "Masala dosa", "description": "Crisp, with chutney", "price": 120,
      "currency": "INR", "is_available": true, "tags": ["vegetarian"], "image_url": null }
  ],
  "page": 1, "per_page": 25, "has_more": false
}</code></pre>
    <h3>Errors</h3>
    <p>Errors return JSON <code>{"error": "message"}</code> with status <code>401</code> (missing/invalid key), <code>403</code> (plan or permission), <code>404</code>, <code>422</code> (validation), <code>429</code> (rate limit) or <code>500</code>.</p>
  </section>

  <section id="webhooks">
    <h2>Webhooks</h2>
    <p>When an event happens we send an HTTPS <code>POST</code> with a JSON body to the URL you configured.</p>
    <table class="tbl small">
      <thead><tr><th>Event</th><th>When</th></tr></thead>
      <tbody><?php foreach ($events as $code => $label): ?><tr><td><code><?= e($code) ?></code></td><td><?= e($label) ?></td></tr><?php endforeach; ?></tbody>
    </table>
    <h3>Headers</h3>
    <pre><code>BizPage-Event: lead.created
BizPage-Delivery: evt_3f9c2a…        (stable across retries — use it to de-duplicate)
BizPage-Signature: t=1767225600,v1=9b7e…  (HMAC-SHA256 of "t" + "." + raw body, key = your signing secret)</code></pre>
    <h3>Verifying signatures</h3>
    <p>Compute the HMAC over the <strong>raw</strong> request body, compare in constant time, and reject timestamps more than 5 minutes old.</p>
    <pre><code class="language-js">import crypto from "node:crypto";

export function verify(secret, header, rawBody) {
  const m = /^t=(\d+),v1=([0-9a-f]{64})$/.exec(header ?? "");
  if (!m || Math.abs(Date.now() / 1000 - Number(m[1])) > 300) return false;
  const expected = crypto.createHmac("sha256", secret).update(`${m[1]}.${rawBody}`).digest("hex");
  return crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(m[2]));
}</code></pre>
    <h3>Retries</h3>
    <p>Any response other than <code>2xx</code>, a timeout, or a connection error counts as a failure. We retry after <?= implode(', ', array_map(fn($s) => $s >= 3600 ? round($s / 3600) . ' h' : round($s / 60) . ' min', $retry)) ?>, six attempts in total. Redirects are not followed. Respond quickly (under 8 seconds) and do the heavy work asynchronously. Endpoints that fail repeatedly are paused automatically.</p>
    <h3>Requirements</h3>
    <p>Targets must be public <code>https://</code> servers on port 443. Private, loopback and link-local addresses are refused.</p>
  </section>

  <section id="zapier">
    <h2>Zapier &amp; Make</h2>
    <p>Connect through Zapier or Make with your API key. The connector subscribes with <code>POST /v1/hooks</code>, uses <code>GET /v1/hooks/samples</code> to build test data, and unsubscribes with <code>POST /v1/hooks/{id}/unsubscribe</code>. Revoking the key pauses those subscriptions.</p>
  </section>

  <section id="samples">
    <h2>Sample payloads</h2>
    <?php foreach ($samples as $event => $payload): ?>
      <h3><code><?= e($event) ?></code></h3>
      <pre><code><?= e(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></code></pre>
    <?php endforeach; ?>
  </section>
</article>
