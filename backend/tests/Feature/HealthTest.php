<?php

use function Pest\Laravel\get;

it('mengembalikan status sehat dari endpoint /up', function () {
    get('/up')->assertStatus(200);
});
