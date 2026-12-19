<?php
/**
 * @var string $base @var string $csrf @var list<array<string, int>> $sizes @var int $missing @var int $batch
 * @var array{inFile: int|null, inDb: int} $puzzles
 */
use function BlackBox\Server\{asset, e};

$total = static fn(string $key): int => array_sum(array_column($sizes, $key));
?>
<p><a href="<?= e($base) ?>/admin/games">‹ Games</a></p>
<h1>Norms</h1>
<p class="muted">
    The norm is the score to beat: M (the fewest rays that settle the layout) times a slack calibrated on the booklet
    games. Only fair layouts (one layout fits all rays) get one. Booklet norms are never changed; computing fills in
    fair, M and the difficulty for them.
</p>

<table>
    <thead><tr><th>Board</th><th class="num">Games</th><th class="num">Booklet</th><th class="num">Computed</th><th class="num">By hand</th><th class="num">Not fair</th><th class="num">Undecided</th><th class="num">Not checked</th></tr></thead>
    <tbody>
    <?php foreach ($sizes as $s): ?>
        <tr>
            <td><?= $s['size'] ?>×<?= $s['size'] ?></td>
            <td class="num"><?= $s['games'] ?></td>
            <td class="num"><?= $s['booklet'] ?></td>
            <td class="num"><?= $s['computed'] ?></td>
            <td class="num"><?= $s['manual'] ?></td>
            <td class="num"><?= $s['unfair'] ?></td>
            <td class="num"><?= $s['undecided'] ?></td>
            <td class="num"><?= $s['missing'] ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (count($sizes) > 1): ?>
        <tr class="total">
            <td>All</td>
            <?php foreach (['games', 'booklet', 'computed', 'manual', 'unfair', 'undecided', 'missing'] as $key): ?>
                <td class="num"><?= $total($key) ?></td>
            <?php endforeach; ?>
        </tr>
    <?php endif; ?>
    </tbody>
</table>
<p class="small muted">Undecided: the solver ran out of steps (it gives up rather than guess). Not checked: the solver never ran on the game.</p>

<section class="card">
    <h2>Puzzles</h2>
    <p>
        The premade puzzles of the web game: fair layouts with a computed norm, made by <code>dev/make-puzzles.mjs</code>
        into <code>sql/puzzles.sql</code>. Importing again adds what is missing and leaves played puzzles as they are.
    </p>
    <form method="post" action="<?= e($base) ?>/admin/games/puzzles/import" class="row">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <button type="submit" class="primary" <?= $puzzles['inFile'] === null ? 'disabled' : '' ?>>Import puzzles</button>
        <span class="muted">
            <?= $puzzles['inDb'] ?> on the site<?= $puzzles['inFile'] === null ? '; sql/puzzles.sql is not on the server.' : ", {$puzzles['inFile']} in the file." ?>
        </span>
    </form>
</section>

<section class="card" id="norms" data-worker="<?= e(asset($base, 'js/norm-worker.js')) ?>"
         data-missing-url="<?= e($base) ?>/admin/games/norms/missing" data-store-url="<?= e($base) ?>/admin/games/norms"
         data-csrf="<?= e($csrf) ?>" data-batch="<?= $batch ?>">
    <h2>Compute missing norms</h2>
    <p>
        Runs the solver in this browser tab, one game at a time, smallest boards first, and saves every
        <?= $batch ?> games. Keep the tab open; Stop saves what is done. An 8×8 game takes under a second,
        a 10×10 a few seconds, a 15×15 with many atoms several minutes.
    </p>
    <div class="row">
        <label>Boards up to
            <select name="max">
                <?php for ($n = 6; $n <= 15; $n++): ?>
                    <option value="<?= $n ?>" <?= $n === 15 ? 'selected' : '' ?>><?= $n ?>×<?= $n ?></option>
                <?php endfor; ?>
            </select>
        </label>
        <button type="button" class="primary" data-start <?= $missing === 0 ? 'disabled' : '' ?>>Start</button>
        <button type="button" data-stop disabled>Stop</button>
        <span class="muted" data-status><?= $missing === 1 ? '1 game' : "$missing games" ?> not checked.</span>
    </div>
    <progress data-progress value="0" max="1" hidden></progress>
    <ol class="small norm-log" data-log reversed></ol>
</section>
