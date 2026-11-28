<?php

it('has no public storefront: the root URL sends guests to sign-in', function () {
    $this->get('/')->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertRedirect('/login');
});

it('has no public registration page', function () {
    $this->get('/register')->assertNotFound();
});
