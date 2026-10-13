<?php

test('les X-Forwarded-Host, -Port et -Prefix envoyés par le client ne changent pas l\'URL', function () {
    $response = $this->get('/', [
        'X-Forwarded-Host' => 'evil.example',
        'X-Forwarded-Port' => '6666',
        'X-Forwarded-Prefix' => '/evil',
    ]);

    $response->assertRedirect();
    expect($response->headers->get('Location'))
        ->not->toContain('evil.example')
        ->not->toContain(':6666')
        ->not->toContain('/evil');
});

test('un X-Forwarded-Proto https produit une redirection en https', function () {
    $response = $this->get('/', ['X-Forwarded-Proto' => 'https']);

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toStartWith('https://');
});
