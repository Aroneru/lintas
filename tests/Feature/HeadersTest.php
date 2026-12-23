<?php

it('can\'t be shown inside another website', function (string $path) {
    $this->get($path)->assertHeader('X-Frame-Options', 'SAMEORIGIN');
})->with(['/', '/login', '/dashboard', '/not-there']);
