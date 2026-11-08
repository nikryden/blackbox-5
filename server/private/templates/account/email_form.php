<?php
/** One field (username or e-mail) and a button: forgotten password, new confirmation link.
 * @var string $base @var string $csrf @var string $title @var string $lead @var string $action @var string $button */
use function BlackBox\Server\e;
?>
<div class="auth">
    <h1 class="brand-title"><a href="<?= e($base) ?>/">BLACKBOX</a></h1>
    <div class="card">
        <h2 class="section-title"><?= e($title) ?></h2>
        <p class="muted"><?= e($lead) ?></p>
        <form method="post" action="<?= e($base . $action) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <label class="field"><span class="field-label">Username or e-mail</span>
                <input class="input" name="login" required maxlength="254" autocomplete="username" autocapitalize="off" spellcheck="false" autofocus>
            </label>
            <button type="submit" class="btn accent big block"><?= e($button) ?></button>
        </form>
    </div>
    <p class="below"><a class="btn link" href="<?= e($base) ?>/login">‹ Sign in</a></p>
</div>
