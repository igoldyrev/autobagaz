<?php

namespace Tests\Feature;

use Tests\TestCase;

class ContactsPageTest extends TestCase
{
    public function test_contacts_page_is_available_and_contains_current_contact_details(): void
    {
        $this->get(route('contacts'))
            ->assertOk()
            ->assertSee('Магазин «Автобагаж»')
            ->assertSee('+7 (342) 288-99-29')
            ->assertSee('autobagaz@yandex.ru')
            ->assertSee('mode=routes&amp;rtext=~58.009168%2C56.184819&amp;ruri=~ymapsbm1%3A%2F%2Forg%3Foid%3D64644902681', escape: false)
            ->assertSee('/content/contacts/shop_autobagaz_dzerzhinskogo-5.jpg', escape: false)
            ->assertSee('catalog-sidebar', escape: false)
            ->assertSee('☰ Категории')
            ->assertSee('112719345');
    }
}
