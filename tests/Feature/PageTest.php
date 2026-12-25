<?php

test('errors have their own page', function () {
    $this->get('/no-such-page')->assertNotFound()->assertInertia(fn ($page) => $page->component('Error')->where('status', 404));
    $this->actingAs(userWith())->get('/users')->assertForbidden()->assertInertia(fn ($page) => $page->component('Error')->where('status', 403));
});

test('responses carry security headers', function () {
    $this->get('/login')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
});
