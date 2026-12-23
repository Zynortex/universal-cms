"""The bundled modules, installed from their own zips: python modules.py <site address>. Runs after scenario.py."""
import glob
import json
import os
import re
import sys
import time
import zipfile

from playwright.sync_api import sync_playwright

from common import check, install_zip, module_row, press, report, sign_in, submit, watch

BASE = sys.argv[1].rstrip('/')


def forms(page):
    """A form with Telegram, which is unreachable here: the visitor must not notice it."""
    page.goto(BASE + '/admin/forms/create')
    page.wait_for_load_state('networkidle')
    page.locator('input[id="form.name"]').fill('Contact us')
    page.locator('input[id$=".label"]').first.fill('Your name')
    page.locator('input[id="form.slug"]').fill('contact')
    page.locator('button[role=switch][id$="on_home"]').click()
    page.locator('input[id$="telegram_token"]').fill('123456:test-token')
    page.locator('input[id$="telegram_chat_id"]').fill('42')
    submit(page)
    page.wait_for_url(re.compile(r'/admin/forms/\d+/edit'))

    page.goto(BASE + '/')
    page.locator('.cms-form input[name^="fields["]').fill('Anna')
    page.wait_for_timeout(3500)
    started = time.time()
    page.locator('.cms-form button').click()
    page.get_by_text('Your message has been sent').wait_for()
    seconds = time.time() - started
    check(f'the visitor gets an answer while Telegram is down ({seconds:.1f} s)', seconds < 2, 'too slow')

    page.wait_for_timeout(6000)
    page.goto(BASE + '/admin/form-submissions')
    page.locator('tr', has_text='Anna').get_by_text('View').click()
    page.wait_for_url(re.compile(r'/admin/form-submissions/\d+$'))
    text = page.locator('main').inner_text()
    check('the submission is saved and the error is visible to the owner', 'Anna' in text and 'Telegram:' in text and 'test-token' not in text, text)


def seo(page):
    """robots.txt and a redirect are answered by the CMS, not by files of the web server."""
    page.goto(BASE + '/admin/seo')
    page.wait_for_load_state('networkidle')
    page.locator('textarea[id$="seo_robots"]').fill('User-agent: *\nDisallow: /private')
    submit(page)
    page.get_by_text('Settings saved').first.wait_for()
    check('robots.txt is edited in the admin panel', page.request.get(BASE + '/robots.txt').text() == 'User-agent: *\nDisallow: /private\n')

    page.goto(BASE + '/admin/redirects')
    page.wait_for_load_state('networkidle')
    page.locator('main button', has_text='New').first.click()
    page.locator('.fi-modal input[id$="from"]').fill('/Old/page.html?id=5')
    page.locator('.fi-modal input[id$="to"]').fill('/blog')
    page.locator('.fi-modal button[type=submit]').first.click()
    page.locator('tr', has_text='/old/page.html?id=5').wait_for()
    answer = page.request.get(BASE + '/old/page.html?id=5', max_redirects=0)
    check('an old address answers 301', (answer.status, answer.headers.get('location')) == (301, BASE.partition('.test')[2] + '/blog'), f'{answer.status} {answer.headers}')
    page.reload()
    check('the visit is counted', re.search(r'/blog\s+1\s', page.locator('tr', has_text='/old/page.html?id=5').inner_text()) is not None)
    html = page.request.get(BASE + '/blog').text()
    check('pages have Open Graph and canonical', f'<link rel="canonical" href="{BASE}/blog">' in html and 'property="og:title"' in html)


def search(page):
    """The search box of the theme finds the post made by scenario.py."""
    page.goto(BASE + '/blog')
    title = page.locator('.card h2 a').first.inner_text()
    page.fill('.site-header input[type=search]', title.split()[0].upper())
    page.press('.site-header input[type=search]', 'Enter')
    page.wait_for_url(re.compile(r'/search\?q='))
    check('the search finds a post and marks the word', page.locator('.search-result mark').count() > 0 and title in page.locator('main').inner_text(), page.locator('main').inner_text())


SCENARIOS = {'forms': forms, 'seo': seo, 'search': search}

with sync_playwright() as p:
    browser = p.chromium.launch()
    page = watch(browser.new_context(viewport={'width': 1280, 'height': 900}, locale='en-US').new_page())
    sign_in(page, BASE)

    for path in sorted(glob.glob('/build/modules/*.zip')):
        with zipfile.ZipFile(path) as z:
            manifest = json.loads(z.read(next(n for n in z.namelist() if n.count('/') == 1 and n.endswith('/module.json'))))
        name, text = manifest['name'], manifest['description']
        if name in ('pages', 'blog'):
            continue
        try:
            if module_row(page, BASE, text).get_by_role('button', name='Disable', exact=True).count():
                press(page, module_row(page, BASE, text), 'Disable', 'Module disabled')
            press(page, module_row(page, BASE, text), 'Delete', 'Module deleted')
            check(f'{name}: the bundled copy is removed', module_row(page, BASE, text).count() == 0)
            with open(path, 'rb') as f:
                install_zip(page, BASE, os.path.basename(path), f.read())
            press(page, module_row(page, BASE, text), 'Enable', 'Module enabled')
            check(f'{name}: installed from a zip and enabled', True)
            if name in SCENARIOS:
                SCENARIOS[name](page)
            press(page, module_row(page, BASE, text), 'Disable', 'Module disabled')
            check(f'{name}: disabled, the site works', page.request.get(BASE + '/').status == 200)
        except Exception as e:
            page.screenshot(path=f'/build/hosting-module-{name}.png')
            check(f'{name}: the scenario runs to the end', False, f'{page.url}: {str(e)[:400]}')

    status = report(BASE)
    browser.close()

sys.exit(status)
