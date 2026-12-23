# SEO-07 и SEO-08. Адреса для проверки после выкладки

Старый счётчик Яндекс Метрики 40650914, поисковые визиты за 7 декабря 2025 года — 6 декабря 2026 года. В исходном отчёте 79 вариантов адресов и 1 134 визита. После удаления параметров атрибуции `ved` и `yandex-source` осталось 77 адресов. Параметр пагинации `page` сохранён.

Локальный прогон текущей ветки по копии каталога через Laravel HTTP-ядро дал четыре прямых ответа `200`, десять цепочек `301 → 200`, пять цепочек `302 → 200` и 58 ответов `404`. Состав каталога может изменить цель или статус брендовых переходов. Правила nginx и Apache в этом прогоне не участвовали.

После публикации выполнить GET для каждого пути на `https://autobagaz.ru`. Записать первый статус, цепочку и конечный URL. Для переходов на фильтр сверить количество товаров. Для прямых замен ожидается один `301`, для временных переходов — доступный каталог с `200`. Для закрытых путей проверить `404`.

| № | Путь входа | Поисковые визиты | Локальная цепочка | Целевой путь | Товаров в фильтре |
|---:|---|---:|---|---|---:|
| 1 | `/` | 422 | 200 | — | — |
| 2 | `/prokat` | 159 | 200 | — | — |
| 3 | `/velokreplenya/krysha` | 87 | 301 → 200 | `/velokrepleniya?mounting_type%5B0%5D=%D0%9D%D0%B0%20%D0%BA%D1%80%D1%8B%D1%88%D1%83` | 5 |
| 4 | `/expidition/nissan` | 66 | 404 | — | — |
| 5 | `/inno/inno-basic` | 50 | 302 → 200 | `/autobagazhniki` | — |
| 6 | `/expidition/duster` | 26 | 404 | — | — |
| 7 | `/expidition/mitsubishi` | 20 | 404 | — | — |
| 8 | `/gallery/ladapriora-26052018-11` | 20 | 404 | — | — |
| 9 | `/autobox` | 17 | 200 | — | — |
| 10 | `/expidition/buxanka` | 16 | 404 | — | — |
| 11 | `/expidition/niva` | 16 | 404 | — | — |
| 12 | `/expidition/toyota` | 16 | 404 | — | — |
| 13 | `/podbor` | 15 | 301 → 200 | `/autobox` | — |
| 14 | `/autobox/terradrive` | 13 | 302 → 200 | `/autobox` | — |
| 15 | `/gallery/chevroletniva-26052018-5` | 10 | 404 | — | — |
| 16 | `/expidition/hunter` | 8 | 404 | — | — |
| 17 | `/expidition/ssangyong` | 8 | 404 | — | — |
| 18 | `/gallery/ladapriora-19032018-8` | 8 | 404 | — | — |
| 19 | `/gallery/chevroletcruze-10042018-13` | 7 | 404 | — | — |
| 20 | `/kreplenya-dlya-lyzh-shoubord` | 7 | 301 → 200 | `/krepleniya-dlya-lyzh-i-snoubordov` | — |
| 21 | `/news/berezniki_shop` | 7 | 404 | — | — |
| 22 | `/reelings` | 7 | 404 | — | — |
| 23 | `/autobox/bonus` | 6 | 301 → 200 | `/autobox?manufacturer%5B0%5D=8` | 3 |
| 24 | `/expidition/gazel` | 6 | 404 | — | — |
| 25 | `/expidition/isuzu` | 6 | 404 | — | — |
| 26 | `/gallery/lada2107-19032018-16` | 6 | 404 | — | — |
| 27 | `/gallery/lada2112-23032018-15` | 6 | 404 | — | — |
| 28 | `/gallery/skodarapid-19032018-9` | 6 | 404 | — | — |
| 29 | `/contacts` | 5 | 200 | — | — |
| 30 | `/inno/roofbox` | 5 | 301 → 200 | `/autobox` | — |
| 31 | `/reelings/granta-liftback` | 5 | 404 | — | — |
| 32 | `/reelings/largus` | 5 | 404 | — | — |
| 33 | `/autobox/lux` | 4 | 301 → 200 | `/autobox?manufacturer%5B0%5D=4` | 3 |
| 34 | `/expidition/universal` | 4 | 404 | — | — |
| 35 | `/gallery` | 4 | 404 | — | — |
| 36 | `/expidition/patriot` | 3 | 404 | — | — |
| 37 | `/autobagazhnik/shtatnye` | 2 | 301 → 200 | `/autobagazhniki/v-shtatnoe-mesto` | — |
| 38 | `/autobox/atlant` | 2 | 302 → 200 | `/autobox` | — |
| 39 | `/autobox/inmax` | 2 | 302 → 200 | `/autobox` | — |
| 40 | `/autobox/yuago` | 2 | 302 → 200 | `/autobox` | — |
| 41 | `/covers/trend` | 2 | 404 | — | — |
| 42 | `/expidition` | 2 | 404 | — | — |
| 43 | `/expidition/chevrolet` | 2 | 404 | — | — |
| 44 | `/expidition/greatwall` | 2 | 404 | — | — |
| 45 | `/expidition/kia` | 2 | 404 | — | — |
| 46 | `/gallery.php?page=2` | 2 | 404 | — | — |
| 47 | `/gallery/hyundaiix35-19032018-9` | 2 | 404 | — | — |
| 48 | `/gallery/opelmokka-19032018-14` | 2 | 404 | — | — |
| 49 | `/inno` | 2 | 404 | — | — |
| 50 | `/inno/new-shadow` | 2 | 301 → 200 | `/autobox` | — |
| 51 | `/reelings/cx5-1` | 2 | 404 | — | — |
| 52 | `/sertificates` | 2 | 404 | — | — |
| 53 | `/velokreplenya/farkop` | 2 | 301 → 200 | `/velokrepleniya?mounting_type%5B0%5D=%D0%9D%D0%B0%20%D1%84%D0%B0%D1%80%D0%BA%D0%BE%D0%BF` | 1 |
| 54 | `/braslets` | 1 | 404 | — | — |
| 55 | `/expidition/landrover` | 1 | 404 | — | — |
| 56 | `/expidition/stairs` | 1 | 404 | — | — |
| 57 | `/farkops` | 1 | 404 | — | — |
| 58 | `/gallery.php?page=4` | 1 | 404 | — | — |
| 59 | `/gallery.php?page=5` | 1 | 404 | — | — |
| 60 | `/gallery/chevroletniva-21042018-13` | 1 | 404 | — | — |
| 61 | `/gallery/kiasportage-01062018-11` | 1 | 404 | — | — |
| 62 | `/gallery/lada2111-19032018-11` | 1 | 404 | — | — |
| 63 | `/gallery/ladaxray-25052018-6` | 1 | 404 | — | — |
| 64 | `/gallery/mazdampv-18032018-10` | 1 | 404 | — | — |
| 65 | `/gallery/suzukigrandvitara-27052018-16` | 1 | 404 | — | — |
| 66 | `/guestbook` | 1 | 404 | — | — |
| 67 | `/guestbook.php?page=2` | 1 | 404 | — | — |
| 68 | `/news` | 1 | 404 | — | — |
| 69 | `/news/3` | 1 | 404 | — | — |
| 70 | `/news/postuplenie-inmax` | 1 | 404 | — | — |
| 71 | `/partners` | 1 | 404 | — | — |
| 72 | `/reelings/ceed` | 1 | 404 | — | — |
| 73 | `/reelings/chevi-m` | 1 | 404 | — | — |
| 74 | `/reelings/creta` | 1 | 404 | — | — |
| 75 | `/reelings/kalina-universal` | 1 | 404 | — | — |
| 76 | `/reelings/logan` | 1 | 404 | — | — |
| 77 | `/special-offers` | 1 | 301 → 200 | `/akcii` | — |
