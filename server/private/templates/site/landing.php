<?php
/**
 * The front page of https://blackbox5.nrc-gbg.se: what BlackBox is, pictures of the real game, the reward badges,
 * why a free account is worth it, live numbers and the best players. Plain HTML and CSS (no JavaScript needed).
 * The pictures are made by server/dev/make-screenshots.mjs; the badges come from Game/Achievements.php.
 * @var string $base @var array<string,mixed>|null $user @var bool $accounts @var bool $registrationOpen
 * @var array<string,mixed>|null $numbers @var list<array<string,mixed>> $top @var string $year
 */
use BlackBox\Server\Game\Achievements;

use function BlackBox\Server\asset;
use function BlackBox\Server\e;

$img = static fn(string $name) => e($base) . '/assets/landing/' . $name;
$play = e($base) . '/play';
$register = e($base) . '/register';
$n = static fn(string $key) => number_format((int)($numbers[$key] ?? 0), 0, '.', ' ');
$showNumbers = $numbers !== null && (int)$numbers['plays'] >= 100; // small numbers sell nothing
$canRegister = !$user && $registrationOpen;
$badgeCount = count(Achievements::ALL);

// The badge wall: a few real badges, shown as a player part-way through would see them.
$medals = ['First steps' => '🌱', 'Skill' => '🎯', 'Persistence' => '🔥', 'Competition' => '🏆', 'Creator' => '🛠️'];
$wall = [
    ['first-solve', 'unlocked'], ['leader', 'unlocked'], ['big-box', 'unlocked'],
    ['speedrunner', 'unlocked'], ['champion-2', 6], ['architect-1', 3],
    ['streak-2', 4], ['record-breaker', 'locked'], ['hit-maker', 'locked'],
];
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BlackBox · Find the hidden atoms</title>
    <meta name="description" content="BlackBox is a free logic puzzle: atoms hide in an 8×8 box, and you find them by firing rays and reading where they come out. Play in your browser or on Windows, earn <?= $badgeCount ?> badges and climb the online leaderboards.">
    <meta property="og:type" content="website">
    <meta property="og:title" content="BlackBox · Find the hidden atoms">
    <meta property="og:description" content="A free deduction puzzle. Fire rays into the box, read the rim, find the atoms. Earn badges, climb the leaderboards.">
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
            <a href="#rewards">Rewards</a>
            <a href="#features">Features</a>
            <a href="<?= e($base) ?>/leaderboards">Leaderboards</a>
        </nav>
        <div class="nav-actions">
            <?php if ($user): ?>
                <span class="nav-user"><span class="dot" aria-hidden="true"></span><?= e($user['username']) ?></span>
                <a class="btn accent" href="<?= $play ?>">Continue playing</a>
            <?php else: ?>
                <?php if ($accounts): ?><a class="btn link" href="<?= e($base) ?>/login?next=%2Fplay">Sign in</a><?php endif; ?>
                <?php if ($canRegister): ?><a class="btn nav-register" href="<?= $register ?>">Create free account</a><?php endif; ?>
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
                    mark every atom, beat the best score and collect badges on the way.
                </p>
                <div class="hero-actions">
                    <?php if ($canRegister): ?>
                        <a class="btn accent big" href="<?= $register ?>">Create a free account</a>
                        <a class="btn big" href="<?= $play ?>">Play as a guest</a>
                    <?php else: ?>
                        <a class="btn accent big" href="<?= $play ?>"><?= $user ? 'Continue playing' : 'Play free in your browser' ?></a>
                        <?php if ($user): ?><a class="btn big" href="<?= e($base) ?>/rewards">See your rewards</a><?php endif; ?>
                    <?php endif; ?>
                </div>
                <?php if ($canRegister): ?>
                    <p class="hero-note">Free, takes a minute. Your scores go on the leaderboards and every game you win
                        counts towards <?= $badgeCount ?> badges.</p>
                <?php endif; ?>
                <ul class="checks-row" aria-label="Good to know">
                    <li>Random puzzles without an account</li>
                    <li><?= $badgeCount ?> badges to earn</li>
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

    <!-- Rewards -->
    <section class="section alt" id="rewards">
        <div class="wrap feature-row">
            <div class="feature-copy">
                <p class="eyebrow">New: rewards</p>
                <h2 class="section-heading"><?= $badgeCount ?> badges. How many can you collect?</h2>
                <p>Solve your first puzzle, crack an 8-atom box, beat the clock with seconds to spare, take first place
                    from another player or make a puzzle everyone wants to play. Every badge tells a story, and the
                    harder ones take real skill.</p>
                <ul class="ticks">
                    <li>Five kinds: first steps, skill, persistence, competition and creator</li>
                    <li>Progress bars show how close you are to the next one</li>
                    <li>Your badge count shows next to your name in the player ranking</li>
                </ul>
                <div class="hero-actions mt24">
                    <?php if ($canRegister): ?>
                        <a class="btn accent big" href="<?= $register ?>">Create a free account and start earning</a>
                    <?php elseif ($user): ?>
                        <a class="btn accent big" href="<?= e($base) ?>/rewards">See your rewards</a>
                    <?php else: ?>
                        <a class="btn big" href="<?= e($base) ?>/rewards">See all badges</a>
                    <?php endif; ?>
                </div>
                <?php if ($canRegister): ?><p class="small-note">Badges are earned by players with a free account.</p><?php endif; ?>
            </div>
            <div class="badge-showcase" aria-label="Examples of reward badges">
                <div class="toast-demo" aria-hidden="true"><span class="toast-dot"></span><span>🏅 Reward unlocked: <strong>Leader</strong>. Take first place on a game from another player.</span></div>
                <div class="badge-wall">
                    <?php foreach ($wall as [$id, $state]):
                        [$group, $title, $description, $goal] = Achievements::ALL[$id];
                        $unlocked = $state === 'unlocked';
                        $progress = is_int($state) && $goal ? $state : null; ?>
                        <div class="badge-card <?= $unlocked ? 'unlocked' : 'locked' ?>" title="<?= e($description) ?>">
                            <span class="badge-medal" aria-hidden="true"><?= $medals[$group] ?? '🏅' ?></span>
                            <div class="badge-text">
                                <div class="strong"><?= e($title) ?></div>
                                <div class="muted small"><?= e($description) ?></div>
                                <?php if ($unlocked): ?>
                                    <div class="success-text small">Unlocked</div>
                                <?php elseif ($progress !== null): ?>
                                    <div class="badge-progress"><span class="bar"><span class="fill p<?= (int)round(10 * $progress / $goal) * 10 ?>"></span></span>
                                        <span class="small muted"><?= $progress ?> / <?= (int)$goal ?></span></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- Showcase -->
    <section class="section" id="features">
        <div class="wrap">
            <div class="feature-row">
                <div class="feature-copy">
                    <p class="eyebrow">Always a next puzzle</p>
                    <h2 class="section-heading">One click to the next challenge</h2>
                    <p>Press <strong>Play a random game</strong> and you get a puzzle from the online library you haven't
                        played yet. Finished one? <strong>Play next game</strong> takes you straight to the next.
                        The newest puzzles and who leads them are right on the start page.</p>
                    <ul class="ticks">
                        <li>Puzzles made by other players, with 3 to 8 atoms</li>
                        <li>Your library syncs by itself: web, phone and the Windows app</li>
                        <li>Or a quick random puzzle with 3 to 8 atoms</li>
                    </ul>
                </div>
                <div class="feature-shot"><img src="<?= $img('home.png') ?>" width="1200" height="800" loading="lazy"
                    alt="The start page of the game: a big Play a random game button, the game library, Create a game, the newest puzzles with their leaders and the rewards."></div>
            </div>

            <div class="feature-row reverse">
                <div class="feature-copy">
                    <p class="eyebrow">Every game, saved</p>
                    <h2 class="section-heading">See how close you were</h2>
                    <p>When you check your answer, the box opens: green atoms you found, red crosses where you guessed
                        wrong, amber atoms you missed. Every game you finish goes into your library with its score,
                        time and a code you can share, so a friend can try the very same puzzle.</p>
                    <ul class="ticks">
                        <li>Time mode: 1, 2, 3, 5 or 10 minutes, or no limit</li>
                        <li>Top 10 for every puzzle, by points or by time</li>
                        <li>New records and personal bests, right when you finish</li>
                    </ul>
                </div>
                <div class="feature-shot"><img src="<?= $img('solved.png') ?>" width="1200" height="800" loading="lazy"
                    alt="A solved game: every atom found and shown in green, with the final score, time and the game's top 10."></div>
            </div>

            <div class="feature-row">
                <div class="feature-copy">
                    <p class="eyebrow">Make your own</p>
                    <h2 class="section-heading">Build a puzzle in seconds</h2>
                    <p>Place atoms by hand and the editor shows, live, what every ray would reveal, so you can check
                        your puzzle is fair before anyone plays it. With an account, your puzzles go online for everyone,
                        and you earn creator badges when other players take them on.</p>
                    <ul class="ticks">
                        <li>Live ray preview on all 32 ports</li>
                        <li>Share it with a short code like K3M9-7TQ2-ZX4PA</li>
                        <li>Only you can rename or delete what you made</li>
                    </ul>
                </div>
                <div class="feature-shot"><img src="<?= $img('editor.png') ?>" width="1200" height="800" loading="lazy"
                    alt="The puzzle editor: atoms placed on the board and every port showing what its ray would do."></div>
            </div>

            <div class="feature-row reverse">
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

    <?php if ($canRegister): ?>
    <!-- Guest or account -->
    <section class="section alt" id="account">
        <div class="wrap narrow-wrap">
            <p class="eyebrow center">Free account</p>
            <h2 class="section-heading center">Play as a guest, or make it count</h2>
            <p class="center">As a guest you can start right away with random puzzles. A free account opens up the rest of
                BlackBox and turns your games into something that lasts.</p>
            <div class="compare" role="table" aria-label="Guest or free account">
                <div class="compare-row compare-head" role="row">
                    <span role="columnheader"></span><span role="columnheader">Guest</span><span role="columnheader" class="accent-text">Free account</span>
                </div>
                <?php foreach ([
                    ['Random puzzles: you choose the atoms and the time mode', true, true],
                    ['The interactive guide, and looking at the leaderboards', true, true],
                    ['Play the puzzles other players made', false, true],
                    ['Your game library, synced everywhere you sign in', false, true],
                    ['Create puzzles and share them with everyone', false, true],
                    ['Your name on the online leaderboards', false, true],
                    ["Earn the $badgeCount reward badges", false, true],
                    ['Same account in the browser and the Windows app', false, true],
                ] as [$what, $guest, $account]): ?>
                    <div class="compare-row" role="row">
                        <span role="cell"><?= e($what) ?></span>
                        <?php foreach ([$guest, $account] as $i => $v): ?>
                            <span role="cell" class="<?= $v === false || ($i === 0 && $v !== true) ? 'no' : 'yes' ?><?= $i === 1 ? ' account-col' : '' ?>">
                                <?= $v === true ? '✓' : ($v === false ? '–' : e($v)) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="hero-actions center-actions mt24">
                <a class="btn accent big" href="<?= $register ?>">Create a free account</a>
            </div>
            <p class="center small-note">Just a username, an e-mail address and a password. No ads, no payments, and you can
                remove your account and scores any time.</p>
        </div>
    </section>
    <?php endif; ?>

    <!-- Feature grid -->
    <section class="section">
        <div class="wrap">
            <p class="eyebrow center">Everything included</p>
            <h2 class="section-heading center">Small game. Lots to it.</h2>
            <div class="grid-features">
                <article><h3>Play anywhere</h3><p>In the browser on your computer or phone, or in the BlackBox app for Windows.</p></article>
                <article><h3>Reward badges</h3><p><?= $badgeCount ?> badges for skill, persistence, competition and the puzzles you make.</p></article>
                <article><h3>One account</h3><p>Sign in on the web and in the app with the same account. Your scores and badges follow you.</p></article>
                <article><h3>Your library</h3><p>Every puzzle you played, with filters, history and your best results. It syncs by itself.</p></article>
                <article><h3>Sound and music</h3><p>A sound for every kind of ray and every reward, background music while you play, or your own sound files.</p></article>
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
                                    <span class="leads"><?= (int)$p['firstPlaces'] ?> <?= (int)$p['firstPlaces'] === 1 ? 'lead' : 'leads' ?><?php
                                        if ((int)($p['rewards'] ?? 0) > 0): ?> · <?= (int)$p['rewards'] ?> 🏅<?php endif; ?></span>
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
                <p>Yes. Playing, making puzzles, the leaderboards, the badges and the account are all free. There are no ads.</p></details>
            <details class="faq"><summary>Do I need an account?</summary>
                <p>Not to start: as a guest you can play random puzzles, choosing the number of atoms and the time mode, try the
                    guide and look at the leaderboards. A free account opens up the rest: the puzzles other players made, your
                    game library, the editor to make and share your own puzzles, your name on the online leaderboards and the
                    reward badges. It follows you to every browser and to the Windows app.</p></details>
            <details class="faq"><summary>What are the reward badges?</summary>
                <p><?= $badgeCount ?> badges for things like your first solve, solving without a wrong check, beating the clock,
                    taking first place from another player, playing on several days in a row and making puzzles others play.
                    They are earned by players with an account; the server checks every one. See them all on the
                    <a href="<?= e($base) ?>/rewards">rewards page</a>.</p></details>
            <details class="faq"><summary>Where does the game come from?</summary>
                <p>Black Box is a classic deduction game invented by Eric Solomon in the 1970s. This version is a modern remake
                    of a BlackBox game first written for Windows in 2012.</p></details>
            <details class="faq"><summary>What happens to my data?</summary>
                <p>We keep your username, e-mail address and your games, scores and badges. Your username is shown on the
                    leaderboards; your e-mail never is. You can remove your account and your scores at any time from your
                    account page.</p></details>
        </div>
    </section>

    <!-- Final call to action -->
    <section class="cta">
        <div class="wrap center">
            <h2>Ready to look inside?</h2>
            <?php if ($canRegister): ?>
                <p class="lead">Make a free account and your first puzzle earns your first badge. It takes about two minutes.
                    Your best score might take a lot longer.</p>
                <div class="hero-actions center-actions">
                    <a class="btn accent big" href="<?= $register ?>">Create a free account</a>
                    <a class="btn big" href="<?= $play ?>">Play as a guest</a>
                </div>
            <?php else: ?>
                <p class="lead">Your first puzzle takes about two minutes. Your best score might take a lot longer.</p>
                <div class="hero-actions center-actions">
                    <a class="btn accent big" href="<?= $play ?>"><?= $user ? 'Continue playing' : 'Play now' ?></a>
                </div>
            <?php endif; ?>
        </div>
    </section>
</main>

<footer class="foot">
    <div class="wrap foot-row">
        <span class="logo small-logo"><span class="logo-mark" aria-hidden="true"><span></span></span>BLACKBOX</span>
        <nav aria-label="More">
            <a href="<?= $play ?>">Play</a>
            <a href="<?= e($base) ?>/leaderboards">Leaderboards</a>
            <a href="<?= e($base) ?>/rewards">Rewards</a>
            <?php if ($accounts): ?>
                <a href="<?= e($base) ?>/<?= $user ? 'account' : 'register' ?>"><?= $user ? 'Your account' : 'Create account' ?></a>
            <?php endif; ?>
        </nav>
        <span class="muted small">© <?= e($year) ?> BlackBox</span>
    </div>
</footer>
</body>
</html>
