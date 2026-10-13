<?php

test('un X-Forwarded-Host envoyé par le client ne change pas le nom du site', function () {
    $response = $this->get('/', ['X-Forwarded-Host' => 'evil.example']);

    $response->assertRedirect();
    expect($response->headers->get('Location'))->not->toContain('evil.example');
});

test('un X-Forwarded-Proto https produit une redirection en https', function () {
    $response = $this->get('/', ['X-Forwarded-Proto' => 'https']);

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toStartWith('https://');
});
