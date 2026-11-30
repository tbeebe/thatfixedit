<h1>About <?= e(config('site_name')) ?></h1>
<div class="prose narrow">
  <p>When you finally solve a stubborn technical problem, the answer usually disappears into a private chat window. This site is a place to put those answers where the next person can find them with an ordinary web search.</p>
  <p>Each page is a real troubleshooting conversation with an AI assistant, such as <strong>Claude</strong> (by Anthropic), ChatGPT or Gemini, shared by the person who had the problem. Every page says which AI was used. At the top is a short summary of <em>what actually fixed it</em>, written or confirmed by that person; below it is the full conversation, so you can see the reasoning, the dead ends and the details.</p>
  <h2>A word of caution</h2>
  <p>These fixes worked for the person who posted them, on their system. Versions, configurations and environments differ. Read the whole conversation, understand what a command does before you run it, and try changes on a test system first.</p>
  <?php if ($lic = content_license()): ?>
  <h2>Reusing what's here</h2>
  <p>The fixes on this site are shared under
    <?= $lic['url'] !== '' ? '<a href="' . e($lic['url']) . '" rel="license">' . e($lic['name']) . '</a>' : e($lic['name']) ?>.
    You may copy, adapt and republish them, including commercially, as long as you credit the person who shared the fix and link to its page.
    You don't need to ask or let anyone know. There's also a <a href="https://github.com/tbeebe/thatfixedit/blob/main/docs/API.md#public-read-api">public API</a> for reading them as data.</p>
  <?php endif; ?>
  <h2>Contributing</h2>
  <p>Posting is limited to approved contributors so the content stays useful. Contributors are asked to remove hostnames, IP addresses, passwords and anything else private before publishing.</p>
</div>
