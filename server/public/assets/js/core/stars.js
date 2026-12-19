// Stars per solve (web only, docs/plan-web-game.md): for a game with a norm (the score to beat), a solve earns
// ★ solved · ★★ at or under the norm · ★★★ at min(norm − 3, 75% of the norm) or better. Rush mode uses the same
// two thresholds for its time bonus. No DOM.

export const MAX_STARS = 3;

/** The highest score that earns three stars: min(norm − 3, 75% of the norm, rounded down). */
export const threeStarScore = (norm) => Math.min(norm - 3, Math.floor((norm * 3) / 4));

/**
 * Stars for a solve with `score` points: 0 when not solved (score null), 1 when the game has no norm.
 * @param {number|null|undefined} score the best solved score, or null
 * @param {number|null|undefined} norm the game's norm, or null
 */
export function starsFor(score, norm) {
    if (score == null) return 0;
    if (norm == null) return 1;
    if (score <= threeStarScore(norm)) return 3;
    return score <= norm ? 2 : 1;
}

/** "★★☆": earned stars, then empty ones up to three. */
export const starText = (stars) => '★'.repeat(stars) + '☆'.repeat(MAX_STARS - stars);

/** The score to reach for the next star after `stars` (null at three stars, or without a norm). */
export function nextStarScore(stars, norm) {
    if (norm == null || stars >= MAX_STARS) return null;
    return stars >= 2 ? threeStarScore(norm) : norm;
}
