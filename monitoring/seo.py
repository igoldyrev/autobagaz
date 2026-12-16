"""Read-only comparison of the public sitemap and Yandex Webmaster data."""
import json
import sys
import urllib.error
import urllib.request
import xml.etree.ElementTree as ET
from datetime import date, timedelta
from pathlib import Path

SITE = 'https://autobagaz.ru'
API = 'https://api.webmaster.yandex.net/v4/user'
IMPORTANT = ['/', '/prokat', '/autobox', '/autobagazhniki', '/velokrepleniya',
             '/ustanovka', '/krepleniya-dlya-lyzh-i-snoubordov', '/podbor-avto', '/contacts']


def locations(url):
    if not url.startswith(SITE + '/'):
        raise ValueError('Unexpected sitemap domain')
    with urllib.request.urlopen(url, timeout=20) as response:
        return [node.text for node in ET.parse(response).findall('.//{*}loc')]


def report():
    token = (Path.home() / '.config/autobagaz/yandex-seo.token').read_text().strip()

    def api(path):
        request = urllib.request.Request(API + path, headers={'Authorization': 'OAuth ' + token})
        with urllib.request.urlopen(request, timeout=30) as response:
            return json.load(response)

    host = f"/{int(api('')['user_id'])}/hosts/https:autobagaz.ru:443/"
    sitemap = SITE + '/sitemap.xml'
    children = locations(sitemap)
    urls = [url for child in children for url in locations(child)]
    current = set(urls)
    if not current or any(not url.startswith(SITE + '/') for url in current):
        raise ValueError('Invalid sitemap contents')

    maps = api(host + 'sitemaps')['sitemaps']
    registered = next((item for item in maps if item['sitemap_url'] == sitemap), {})
    summary = api(host + 'summary')
    indexed = set()
    offset = 0
    while True:
        page = api(host + f'search-urls/in-search/samples?limit=100&offset={offset}')
        indexed.update(item['url'] for item in page['samples'])
        offset += len(page['samples'])
        if offset >= page['count'] or not page['samples']:
            break

    today = date.today()
    start = today - timedelta(days=7)
    history = api(host + f'indexing/history?date_from={start}&date_to={today}')['indicators']
    groups = {'products': SITE + '/products/', 'fitment': SITE + '/autobagazhniki/'}
    return {
        'date': str(today), 'sitemap_urls': len(current), 'duplicates': len(urls) - len(current),
        'children': len(children),
        'yandex_sitemap': {k: registered.get(k) for k in
                           ('last_access_date', 'urls_count', 'children_count', 'errors_count')},
        'searchable': summary['searchable_pages_count'], 'excluded': summary['excluded_pages_count'],
        'sample_count': page['count'], 'sample_unique': len(indexed),
        'matched': len(current & indexed), 'outside_sitemap': len(indexed - current),
        'groups': {name: {'total': sum(url.startswith(prefix) for url in current),
                          'matched': sum(url.startswith(prefix) for url in current & indexed)}
                   for name, prefix in groups.items()},
        'missing_in_sample': [path for path in IMPORTANT if SITE + path not in indexed],
        'crawl_previous_7_days': {k: sum(i['value'] for i in values
                                         if str(start) <= i['date'][:10] < str(today))
                                  for k, values in history.items()},
    }


if __name__ == '__main__':
    try:
        print(json.dumps(report(), ensure_ascii=False, indent=2))
    except (OSError, ValueError, KeyError, ET.ParseError) as error:
        sys.exit(f'Webmaster check failed: {type(error).__name__} {getattr(error, "code", "")}')
