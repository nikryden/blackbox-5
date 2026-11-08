<?php
/**
 * The front page of https://blackbox5.nrc-gbg.se: what BlackBox is, pictures of the real game, live numbers and
 * the best players. Plain HTML and CSS (no JavaScript needed). The pictures are made by server/dev/make-screenshots.mjs.
 * @var string $base @var array<string,mixed>|null $user @var bool $accounts @var bool $registrationOpen
 * @var array<string,mixed>|null $numbers @var list<array<string,mixed>> $top @var string $year
 */
use function BlackBox\Server\asset;
use function BlackBox\Server\e;

$img = static fn(string $name) => e($base) . '/assets/landing/' . $name;
$play = e($base) . '/play';
$n = static fn(string $key) => number_format((int)($numbers[$key] ?? 0), 0, '.', ' ');
$showNumbers = $numbers !== null && (int)$numbers['plays'] >= 100; // small numbers sell nothing
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BlackBox · Find the hidden atoms</title>
    <meta name="description" content="BlackBox is a free logic puzzle: atoms hide in an 8×8 box, and you find them by firing rays and reading where they come out. Play in your browser or on Windows, with online leaderboards.">
    <meta property="og:type" content="website">
    <meta property="og:title" content="BlackBox · Find the hidden atoms">
    <meta property="og:description" content="A free deduction puzzle. Fire rays into the box, read the rim, find the atoms. Play in your browser, climb the leaderboards.">
    <meta property="og:image" content="<?= $img('og.png') ?>">
    <meta name="theme-color" content="#0d1117">
    <link rel="stylesheet" href="<?= e(asset($base, 'app.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset($base, 'landing.css')) ?>">
    <link rel="icon" href="<?= e($base) ?>/assets/favicon.svg" type="image/svg+xml">
</head>
<body class="landing">

<header class="nav">
    <div class="wrap nav-row">
        <a class="logo" href="<?= e($base) ?>/" aria-label="BlackBox home">
            <span class="logo-mark" aria-hidden="true"><span></span></span>BLACKBOX
        </a>
        <nav class="nav-links" aria-label="Sections">
            <a href="#how">How to play</a>
            <a href="#features">Features</a>
            <a href="<?= e($base) ?>/leaderboards">Leaderboards</a>
        </nav>
        <div class="nav-actions">
            <?php if ($user): ?>
                <span class="nav-user"><span class="dot" aria-hidden="true"></span><?= e($user['username']) ?></span>
                <a class="btn accent" href="<?= $play ?>">Continue playing</a>
            <?php else: ?>
                <?php if ($accounts): ?><a class="btn link" href="<?= e($base) ?>/login?next=%2Fplay">Sign in</a><?php endif; ?>
                <a class="btn accent" href="<?= $play ?>">Play now</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main>
    <!-- Hero -->
    <section class="hero">
        <div class="wrap hero-grid">
            <div class="hero-copy">
                <p class="eyebrow">A logic puzzle of light and atoms</p>
                <h1>Something is hiding in the box.<br><span class="accent-text">Find it.</span></h1>
                <p class="lead">
                    Atoms are hidden in an 8×8 box. Fire rays in from the edge and watch where they come out:
                    absorbed, bounced back or bent around a corner. Every ray is a clue. Use as few as you can,
                    mark every atom, and beat the best score.
                </p>
                <div class="hero-actions">
                    <a class="btn accent big" href="<?= $play ?>">Play free in your browser</a>
                    <?php if (!$user && $registrationOpen): ?>
                        <a class="btn big" href="<?= e($base) ?>/register">Create a free account</a>
                    <?php endif; ?>
                </div>
                <ul class="checks-row" aria-label="Good to know">
                    <li>No download</li>
                    <li>No account needed to play</li>
                    <li>Works on your phone</li>
                </ul>
            </div>
            <div class="hero-shot">
                <img src="<?= $img('hero.png') ?>" width="1200" height="800"
                     alt="The BlackBox game: an 8 by 8 board with numbered ports around it, coloured markers where rays came out, and the score panel.">
            </div>
        </div>
    </section>

    <?php if ($showNumbers): ?>
    <!-- Live numbers -->
    <section class="numbers" aria-label="BlackBox in numbers">
        <div class="wrap numbers-row">
            <div><strong><?= $n('plays') ?></strong><span>games played</span></div>
            <div><strong><?= $n('solved') ?></strong><span>puzzles solved</span></div>
            <div><strong><?= $n('games') ?></strong><span>puzzles online</span></div>
            <div><strong><?= $n('players') ?></strong><span>players</span></div>
        </div>
    </section>
    <?php endif; ?>

    <!-- How to play -->
    <section class="section" id="how">
        <div class="wrap">
            <p class="eyebrow center">How to play</p>
            <h2 class="section-heading center">Three kinds of clues. One right answer.</h2>
            <div class="steps">
                <article class="step">
                    <div class="step-art"><span class="legend-dot hit">H</span></div>
                    <h3>Hit</h3>
                    <p>The ray ran straight into an atom and never came out. Costs 1 point.</p>
                </article>
                <article class="step">
                    <div class="step-art"><span class="legend-dot reflection">R</span></div>
                    <h3>Reflection</h3>
                    <p>The ray came back out where it went in. An atom is near the edge, or two atoms sent it back. Costs 1 point.</p>
                </article>
                <article class="step">
                    <div class="step-art"><span class="legend-dot detour">1</span><span class="legend-dot detour">1</span></div>
                    <h3>Detour</h3>
                    <p>The ray came out somewhere else. Both ends get the same number and colour. Costs 1 point.</p>
                </article>
            </div>
            <p class="rule">
                An atom diagonally ahead turns a ray 90° away from it. When you think you know where every atom is,
                mark them and check. Each atom in the wrong place costs 5 points, and you keep looking: the answer is
                only shown when every atom is right. <strong>Lowest score wins.</strong>
            </p>
            <p class="center"><a class="btn" href="<?= e($base) ?>/guide">Try the interactive guide</a></p>
        </div>
    </section>

    <!-- Showcase -->
    <section class="section alt" id="features">
        <div class="wrap">
            <div class="feature-row">
                <div class="feature-copy">
                    <p class="eyebrow">Every game, saved</p>
                    <h2 class="section-heading">See how close you were</h2>
                    <p>When you check your answer, the box opens: green atoms you found, red crosses where you guessed
                        wrong, amber atoms you missed. Every game you finish goes into your library with its score,
                        time and a code you can share, so a friend can try the very same puzzle.</p>
                    <ul class="ticks">
                        <li>Random puzzles with 3 to 8 atoms</li>
                        <li>Time mode: 1, 2, 3, 5 or 10 minutes, or no limit</li>
                        <li>Top 10 for every puzzle, by points or by time</li>
                    </ul>
                </div>
                <div class="feature-shot"><img src="<?= $img('solved.png') ?>" width="1200" height="800" loading="lazy"
                    alt="A solved game: every atom found and shown in green, with the final score, time and the game's top 10."></div>
            </div>

            <div class="feature-row reverse">
                <div class="feature-copy">
                    <p class="eyebrow">Make your own</p>
                    <h2 class="section-heading">Build a puzzle in seconds</h2>
                    <p>Place atoms by hand and the editor shows, live, what every ray would reveal, so you can check
                        your puzzle is fair before anyone plays it. Signed in, your puzzles go online for everyone.</p>
                    <ul class="ticks">
                        <li>Live ray preview on all 32 ports</li>
                        <li>Share it with a short code like K3M9-7TQ2-ZX4PA</li>
                        <li>Only you can rename or delete what you made</li>
                    </ul>
                </div>
                <div class="feature-shot"><img src="<?= $img('editor.png') ?>" width="1200" height="800" loading="lazy"
                    alt="The puzzle editor: atoms placed on the board and every port showing what its ray would do."></div>
            </div>

            <div class="feature-row">
                <div class="feature-copy">
                    <p class="eyebrow">Compete</p>
                    <h2 class="section-heading">Climb the leaderboards</h2>
                    <p>Every puzzle has its own leaderboard, and players are ranked by how many puzzles they lead.
                        The server replays every play to check the score, so the top spots are earned.</p>
                    <a class="btn" href="<?= e($base) ?>/leaderboards">See the leaderboards</a>
                </div>
                <div class="feature-shot"><img src="<?= $img('leaderboards.png') ?>" width="1200" height="800" loading="lazy"
                    alt="Leaderboards: a ranking of players and a top 10 for each puzzle."></div>
            </div>
        </div>
    </section>

    <!-- Feature grid -->
    <section class="section">
        <div class="wrap">
            <p class="eyebrow center">Everything included</p>
            <h2 class="section-heading center">Small game. Lots to it.</h2>
            <div class="grid-features">
                <article><h3>Play anywhere</h3><p>In the browser on your computer or phone, or in the BlackBox app for Windows.</p></article>
                <article><h3>One account</h3><p>Sign in on the web and in the app with the same account. Your scores follow you.</p></article>
                <article><h3>Safe sign-in</h3><p>E-mail confirmation and optional two-factor authentication with any authenticator app.</p></article>
                <article><h3>Your library</h3><p>Every puzzle you played, with filters, history and your best results.</p></article>
                <article><h3>Sound and music</h3><p>A sound for every kind of ray, background music while you play, or your own sound files.</p></article>
                <article><h3>Fair scores</h3><p>Each score is recalculated by the server from your rays and guesses. No shortcuts.</p></article>
            </div>
        </div>
    </section>

    <!-- Phone + top players -->
    <section class="section alt">
        <div class="wrap split-row">
            <div class="phone-shot">
                <img src="<?= $img('phone.png') ?>" width="390" height="844" loading="lazy"
                     alt="BlackBox on a phone: the board fills the screen with the score below.">
            </div>
            <div class="split-copy">
                <p class="eyebrow">On the go</p>
                <h2 class="section-heading">A puzzle in your pocket</h2>
                <p>The board scales to any screen. Play a quick random puzzle on the bus, then finish your streak on the
                    big screen at home.</p>
                <?php if ($top !== []): ?>
                    <div class="top-card">
                        <h3>Top players right now</h3>
                        <ol class="top-list">
                            <?php foreach ($top as $p): ?>
                                <li class="rank-<?= (int)$p['rank'] ?>">
                                    <span class="badge"><?= (int)$p['rank'] ?></span>
                                    <span class="name"><?= e($p['playerName']) ?></span>
                                    <span class="leads"><?= (int)$p['firstPlaces'] ?> <?= (int)$p['firstPlaces'] === 1 ? 'lead' : 'leads' ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                        <a href="<?= e($base) ?>/leaderboards">All leaderboards ›</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- FAQ -->
    <section class="section">
        <div class="wrap narrow-wrap">
            <h2 class="section-heading center">Questions</h2>
            <details class="faq"><summary>Is BlackBox free?</summary>
                <p>Yes. Playing, making puzzles and the leaderboards are all free.</p></details>
            <details class="faq"><summary>Do I need an account?</summary>
                <p>No. You can play right away as a guest; your games are kept in your browser. Create an account when you want
                    your scores on the online leaderboards and to use them in the Windows app too.</p></details>
            <details class="faq"><summary>Where does the game come from?</summary>
                <p>Black Box is a classic deduction game invented by Eric Solomon in the 1970s. This version is a modern remake
                    of a BlackBox game first written for Windows in 2012.</p></details>
            <details class="faq"><summary>What happens to my data?</summary>
                <p>We keep your username, e-mail address and your games and scores. Your username is shown on the leaderboards;
                    your e-mail never is. You can remove your account and your scores at any time from your account page.</p></details>
        </div>
    </section>

    <!-- Final call to action -->
    <section class="cta">
        <div class="wrap center">
            <h2>Ready to look inside?</h2>
            <p class="lead">Your first puzzle takes about two minutes. Your best score might take a lot longer.</p>
            <div class="hero-actions center-actions">
                <a class="btn accent big" href="<?= $play ?>">Play now</a>
                <?php if (!$user && $registrationOpen): ?><a class="btn big" href="<?= e($base) ?>/register">Create a free account</a><?php endif; ?>
            </div>
        </div>
    </section>
</main>

<footer class="foot">
    <div class="wrap foot-row">
        <span class="logo small-logo"><span class="logo-mark" aria-hidden="true"><span></span></span>BLACKBOX</span>
        <nav aria-label="More">
            <a href="<?= $play ?>">Play</a>
            <a href="<?= e($base) ?>/leaderboards">Leaderboards</a>
            <?php if ($accounts): ?>
                <a href="<?= e($base) ?>/<?= $user ? 'account' : 'register' ?>"><?= $user ? 'Your account' : 'Create account' ?></a>
            <?php endif; ?>
        </nav>
        <span class="muted small">© <?= e($year) ?> BlackBox</span>
    </div>
</footer>
</body>
</html>
