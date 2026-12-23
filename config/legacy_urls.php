<?php

return [
    '/velokreplenya' => ['route' => 'catalog.bike-racks.index'],
    '/kreplenya-dlya-lyzh-shoubord' => ['route' => 'catalog.ski-racks.index'],
    '/special-offers' => ['route' => 'promotions.index'],
    '/velokreplenya/krysha' => ['route' => 'catalog.bike-racks.index', 'parameters' => ['mounting_type' => ['На крышу']]],
    '/velokreplenya/farkop' => ['route' => 'catalog.bike-racks.index', 'parameters' => ['mounting_type' => ['На фаркоп']]],
    '/autobagazhnik/reelings' => ['route' => 'catalog.autobagazhniki.show', 'parameters' => ['category' => 'na-reylingi']],
    '/autobagazhnik/shtatnye' => ['route' => 'catalog.autobagazhniki.show', 'parameters' => ['category' => 'v-shtatnoe-mesto']],
    '/autobagazhnik/smooth' => ['route' => 'catalog.autobagazhniki.index'],
    '/autobagazhnik/vodostok' => ['route' => 'catalog.autobagazhniki.index'],
    '/autobox/vetlan' => ['route' => 'catalog.auto-boxes.index', 'manufacturer' => 'VetlaN'],
    '/autobox/atlant' => ['route' => 'catalog.auto-boxes.index', 'manufacturer' => 'Atlant', 'catalog_if_empty' => true],
    '/autobox/yuago' => ['route' => 'catalog.auto-boxes.index', 'manufacturer' => 'Yuago', 'catalog_if_empty' => true],
    '/autobox/turino' => ['route' => 'catalog.auto-boxes.index', 'manufacturer' => 'Turino', 'catalog_if_empty' => true],
    '/autobox/lux' => ['route' => 'catalog.auto-boxes.index', 'manufacturer' => 'Lux'],
    '/autobox/inmax' => ['route' => 'catalog.auto-boxes.index', 'manufacturer' => 'Inmax', 'catalog_if_empty' => true],
    '/autobox/terradrive' => ['route' => 'catalog.auto-boxes.index', 'manufacturer' => 'Terra Drive', 'catalog_if_empty' => true],
    '/autobox/bonus' => ['route' => 'catalog.auto-boxes.index', 'manufacturer' => 'Koffer Bonus'],
    '/autobox/nobu' => ['route' => 'catalog.auto-boxes.index', 'manufacturer' => 'Nobu'],

    '/inno/inno-basic' => ['route' => 'catalog.autobagazhniki.index', 'manufacturer' => 'Inno', 'catalog_if_empty' => true, 'catalog_if_missing' => true],
    '/inno/inno-boxes' => ['route' => 'catalog.auto-boxes.index', 'manufacturer' => 'Inno', 'catalog_if_empty' => true, 'catalog_if_missing' => true],
    '/inno/new-shadow' => ['route' => 'catalog.auto-boxes.index'],
    '/inno/roofbox' => ['route' => 'catalog.auto-boxes.index'],
    '/podbor' => ['route' => 'catalog.auto-boxes.index'],
    '/buy/reelingskrepysh' => ['route' => 'products.show', 'parameters' => ['product' => 'bagaznik-na-reilingi-krepys']],
    '/buy/statnyec15' => ['route' => 'products.show', 'parameters' => ['product' => 'bagaznik-v-statnye-mesta-s-15']],
    '/buy/vk2' => ['route' => 'products.show', 'parameters' => ['product' => 'velokreplenie-lux-bike-1']],
    '/buy/shtatnye' => ['route' => 'catalog.autobagazhniki.show', 'parameters' => ['category' => 'v-shtatnoe-mesto']],

    '/user-agreement' => ['route' => 'privacy-policy'],
];
