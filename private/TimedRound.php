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
        string $changeKey,
        string $windowId,
        ?Catalog $catalog = null,
        bool $choiceOnly = false,
    ): void {
        if ($answers === null) {
            throw new GameError(422, 'invalid_answers', 'Der Antwortstand ist ungültig.');
        }
        foreach ($answers as $category => $answer) {
            if (!$choiceOnly && ($rules[$category] ?? null) === 'text') {
                continue;
            }
            if (!isset($round['options'][$category])
                || ($answer !== '' && !in_array($answer, array_column($round['options'][$category], 'id'), true))) {
                throw new GameError(422, 'invalid_answers', 'Diese Auswahl gehört nicht zur aktuellen Runde.');
            }
        }
        // New edits can repeat earlier values or arrive out of order. Only accepted IDs identify retries.
        if (isset($round['acceptedChanges'][$playerId][$changeKey])) {
            return;
        }
        $round['acceptedChanges'][$playerId][$changeKey] = true;
        $previous = $round['responses'][$playerId] ?? null;
        foreach ($rules as $category => $mode) {
            $confirmed = $previous['answers'][$category] ?? '';
            if ($mode === 'choice' && $confirmed !== '') {
                $answers[$category] = $confirmed;
            }
        }
        if ($choiceOnly) {
            // A choice from any window must not replace text or supersede a queued text edit.
            $previousAnswers = $previous['answers'] ?? [];
            $answers = array_diff($answers, ['']) + $previousAnswers;
            if ($answers == $previousAnswers) {
                // Acknowledge the delivery without rating an unchanged stand again.
                return;
            }
        }
        ['correctCategories' => $correct, 'complete' => $complete] = Catalog::evaluateTip($round, $rules, $answers, $catalog);
        // The locked room revision orders new hits accepted in the same millisecond.
        $hit = $complete ? ($previous['hit'] ?? [$now, $revision]) : null;
        $response = $choiceOnly && $previous !== null
            ? $previous : ['windowId' => $windowId, 'revision' => $choiceOnly ? 0 : $revision];
        $response['answers'] = $answers;
        $response['hit'] = $hit;
        $response['correctCategories'] = $correct;
        $round['responses'][$playerId] = $response;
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
}
