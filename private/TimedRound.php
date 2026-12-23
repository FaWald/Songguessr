<?php
declare(strict_types=1);

final class TimedRound
{
    public static function expired(array $round, int $now): bool
    {
        return isset($round['answerEndsAt']) && $now >= $round['answerEndsAt'];
    }

    public static function save(
        array &$round,
        array $rules,
        string $playerId,
        ?array $answers,
        int $now,
        int $revision,
        ?string $changeKey = null,
        string $windowId = '',
    ): void {
        if ($answers === null) {
            throw new GameError(422, 'invalid_answers', 'Der Antwortstand ist ungültig.');
        }
        foreach ($answers as $category => $answer) {
            if (($rules[$category] ?? null) === 'text') {
                continue;
            }
            if (!isset($round['options'][$category])
                || ($answer !== '' && !in_array($answer, array_column($round['options'][$category], 'id'), true))) {
                throw new GameError(422, 'invalid_answers', 'Diese Auswahl gehört nicht zur aktuellen Runde.');
            }
        }
        // New edits can repeat earlier values or arrive out of order. Only accepted IDs identify retries.
        if ($changeKey !== null) {
            if (isset($round['acceptedChanges'][$playerId][$changeKey])) {
                return;
            }
            $round['acceptedChanges'][$playerId][$changeKey] = true;
        }
        // The locked room revision orders new hits accepted in the same millisecond.
        $hit = Catalog::correct($round, $rules, $answers)
            ? ($round['responses'][$playerId]['hit'] ?? [$now, $revision])
            : null;
        $round['responses'][$playerId] = ['answers' => $answers, 'hit' => $hit, 'windowId' => $windowId];
    }

    public static function winner(array $round): ?string
    {
        $winner = $earliest = null;
        foreach ($round['responses'] ?? [] as $playerId => $response) {
            $hit = $response['hit'];
            if ($hit !== null && ($earliest === null || $hit < $earliest)) {
                $earliest = $hit;
                $winner = $playerId;
            }
        }
        return $winner;
    }

    public static function feedback(array $round, array $rules, string $playerId, ?string $winnerId): string
    {
        $response = $round['responses'][$playerId] ?? null;
        if (isset($response['hit'])) {
            return $playerId === $winnerId ? 'correct' : 'late';
        }
        foreach ($rules as $category => $mode) {
            if ($mode !== 'off' && preg_match('/\A\s*\z/u', $response['answers'][$category] ?? '')) {
                return 'incomplete';
            }
        }
        return 'wrong';
    }
}
