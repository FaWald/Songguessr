<?php
declare(strict_types=1);

function lobbyRuleCases(): iterable
{
    // Title, artist, then the expected answer time for year off / text / choice (AK-02).
    foreach ([
        ['off', 'off', ['invalid', null, 15]],
        ['off', 'text', [null, null, 15]],
        ['off', 'choice', [15, 15, 15]],
        ['text', 'off', [null, null, 15]],
        ['text', 'text', [null, null, 15]],
        ['text', 'choice', [15, 15, 15]],
        ['choice', 'off', [15, 15, 15]],
        ['choice', 'text', [15, 15, 15]],
        ['choice', 'choice', [15, 15, 15]],
    ] as [$title, $artist, $expected]) {
        foreach (['off', 'text', 'choice'] as $index => $year) {
            yield [compact('title', 'artist', 'year'), $expected[$index]];
        }
    }
}
