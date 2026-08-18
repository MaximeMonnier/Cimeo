<?php

// `/` n'est plus la page publique du starter : c'est la carte d'accueil (`home`), derrière
// `auth`. Le test attendait 200 et recevait 302 — c'est le test qui datait, pas la route.
it('redirige un visiteur non connecté vers la page de connexion', function () {
    $this->get('/')->assertRedirect(route('login'));
});
