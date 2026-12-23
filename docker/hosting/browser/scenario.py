"""One site, start to finish, the way its owner does it: only a browser.

python scenario.py <site address> <database name>
"""
import io
import re
import struct
import sys
import time
import zipfile
import zlib

from playwright.sync_api import sync_playwright

BASE, DATABASE = sys.argv[1].rstrip('/'), sys.argv[2]
EMAIL, PASSWORD = 'owner@example.test', 'local-test-password'
failures, problems = [], []


def check(name, passed, detail=''):
    print(('ok    ' if passed else 'FAIL  ') + name + ('' if passed else f'  {detail}'), flush=True)
    if not passed:
        failures.append(name)


def picture(width=640, height=360):
    rows = b''.join(b'\0' + bytes(v for x in range(width) for v in (40, 90 + x % 120, 160)) for _ in range(height))
    chunk = lambda kind, data: struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data))
    return b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', width, height, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(rows)) + chunk(b'IEND', b'')


def module_zip():
    data = io.BytesIO()
    with zipfile.ZipFile(data, 'w') as z:
        z.writestr('hello/module.json', '{"name": "hello", "title": "Hello", "description": "A greeting page.", "version": "1.0.0", '
                   '"requires": {"cms": "^0.1"}, "provider": "Modules\\\\Hello\\\\HelloServiceProvider"}')
        z.writestr('hello/src/HelloServiceProvider.php', '<?php\n\nnamespace Modules\\Hello;\n\nclass HelloServiceProvider extends \\App\\Cms\\Modules\\ModuleServiceProvider {}\n')
        z.writestr('hello/routes/web.php', "<?php\n\nIlluminate\\Support\\Facades\\Route::get('hello', fn () => 'Hello from a module');\n")
    return data.getvalue()


def watch(page):
    page.set_default_timeout(20000)
    page.on('pageerror', lambda e: problems.append(f'script error on {page.url}: {e}'))
    page.on('response', lambda r: problems.append(f'{r.status} {r.request.method} {r.url}') if r.status >= 400 else None)
    page.on('requestfailed', lambda r: problems.append(f'failed {r.url} {r.failure}') if 'ERR_ABORTED' not in str(r.failure) else None)
    return page


def submit(page):
    page.evaluate("document.querySelector('form#form, form[wire\\\\:submit]').requestSubmit()")


def upload(page, name, data, mime, scope=''):
    field = f'{scope} .filepond--root input[type=file]'.strip()
    page.wait_for_selector(field, state='attached')
    page.wait_for_timeout(500)
    page.set_input_files(field, {'name': name, 'mimeType': mime, 'buffer': data})
    page.wait_for_selector(f'{scope} .filepond--item[data-filepond-item-state=processing-complete]'.strip())


with sync_playwright() as p:
    browser = p.chromium.launch()
    context = browser.new_context(viewport={'width': 1280, 'height': 900}, locale='en-US')
    page = watch(context.new_page())
    try:
        # Installer
        page.goto(BASE + '/')
        check('a new site opens the installer', page.url.startswith(BASE + '/install'), page.url)
        check('all hosting requirements are met', page.locator('.fail').count() == 0, page.locator('.fail').all_inner_texts())
        for field, value in {'db_host': 'mysql', 'db_database': DATABASE, 'db_username': DATABASE, 'db_password': 'secret', 'site_name': 'Hosting test',
                             'admin_name': 'Owner', 'admin_email': EMAIL, 'admin_password': PASSWORD, 'admin_password_confirmation': PASSWORD}.items():
            page.fill('#' + field, value)
        started = time.time()
        page.click('button[type=submit]')
        page.wait_for_url(BASE + '/admin', timeout=60000)
        check(f'the installer finishes ({time.time() - started:.1f} s)', True)

        # A new visitor signs in
        page = watch(browser.new_context(viewport={'width': 1280, 'height': 900}, locale='en-US').new_page())
        page.goto(BASE + '/admin')
        page.fill('input[type=email]', EMAIL)
        page.fill('input[type=password]', PASSWORD)
        page.click('button[type=submit]')
        page.wait_for_url(BASE + '/admin')
        page.wait_for_load_state('networkidle')
        check('the owner signs in', page.get_by_text('Welcome').count() > 0)

        # A post with a cover
        page.goto(BASE + '/admin/posts/create')
        page.wait_for_selector('.tiptap')
        page.locator('input[type=text]').first.fill('First news')
        page.locator('.tiptap').first.click()
        page.keyboard.type('Text of the news')
        page.locator('input[id$=slug]').fill('first-news')
        upload(page, 'cover.png', picture(), 'image/png')
        status = page.locator('select[id$=status]')
        status.select_option('published') if status.count() else (page.locator('[id$=status]').first.click(), page.get_by_role('option', name='Published').click())
        submit(page)
        page.wait_for_url(re.compile(r'/admin/posts/\d+/edit'))
        response = page.goto(BASE + '/blog/first-news')
        cover = page.locator('img.cover')
        check('the post is on the site', response.status == 200 and page.get_by_text('Text of the news').count() == 1)
        check('its cover is visible', cover.count() == 1 and cover.evaluate('async e => { await e.decode().catch(() => 0); return e.naturalWidth }') == 640)

        # Media library
        page.goto(BASE + '/admin/media/create')
        upload(page, 'photo.png', picture(320, 200), 'image/png')
        submit(page)
        page.wait_for_url(re.compile(r'/admin/media(/\d+/edit)?$'))
        page.goto(BASE + '/admin/media')
        link = page.locator('table a[target=_blank]').first.get_attribute('href')
        photo = page.request.get(link)
        check('a picture is uploaded to the media library', link.startswith(BASE + '/uploads/') and photo.status == 200 and photo.headers['content-type'] == 'image/png', f'{link} {photo.status}')

        page.goto(BASE + '/admin/media/create')
        page.wait_for_selector('.filepond--root input[type=file]', state='attached')
        page.wait_for_timeout(500)
        page.set_input_files('.filepond--root input[type=file]', {'name': 'big.png', 'mimeType': 'image/png', 'buffer': picture(64, 64) + bytes(3 * 1024 * 1024)})
        page.wait_for_timeout(1500)
        text = page.locator('.filepond--root').inner_text()
        check('a file over the hosting limit is refused with a reason', 'too large' in text and page.get_by_text('Up to 2 MB').count() == 1, text)

        # A module from a zip
        page.goto(BASE + '/admin/modules')
        page.get_by_role('button', name='Install from zip').click()
        upload(page, 'hello.zip', module_zip(), 'application/zip', '.fi-modal')
        page.locator('.fi-modal button[type=submit]').last.click()
        page.get_by_text('Module installed').wait_for()
        row = page.locator('tr', has_text='A greeting page')
        row.get_by_role('button', name='Enable').click()
        page.get_by_text('Module enabled').wait_for()
        check('a module from a zip works', page.request.get(BASE + '/hello').text() == 'Hello from a module')
        page.goto(BASE + '/admin/modules')
        page.locator('tr', has_text='A greeting page').get_by_role('button', name='Disable').click()
        confirm = page.locator('.fi-modal button', has_text=re.compile('Confirm|Disable'))
        page.wait_for_timeout(700)
        if confirm.count() and confirm.last.is_visible():
            confirm.last.click()
        page.get_by_text('Module disabled').wait_for()
        check('a disabled module stops answering', page.request.get(BASE + '/hello').status == 404)

        # The site itself
        response = page.goto(BASE + '/')
        check('the home page has the theme styles', response.status == 200 and page.evaluate("getComputedStyle(document.querySelector('.site-header')).borderBottomStyle") == 'solid')
        page.locator('.main-menu a', has_text='Blog').click()
        page.wait_for_load_state()
        check('menu links stay inside the site', page.url == BASE + '/blog' and page.locator('h1').inner_text() == 'Blog', page.url)
        page.goto(BASE + '/')
        page.locator('.main-menu a', has_text='Home').click()
        page.wait_for_load_state()
        check('the home link opens the home page', page.url.rstrip('/') == BASE, page.url)
        check('sitemap.xml has the site addresses', BASE + '/blog/first-news' in page.request.get(BASE + '/sitemap.xml').text())
        for address, target in {'/blog/': '/blog', '/blog/?page=2': '/blog?page=2', '/%D0%BE/': '/%D0%BE'}.items():
            slash = page.request.get(BASE + address, max_redirects=0)
            check(f'{address} redirects to {target}', slash.status == 301 and slash.headers['location'] == BASE + target, slash.headers.get('location'))
    except Exception as e:
        page.screenshot(path=f'/build/hosting-{DATABASE}.png')
        check('the scenario runs to the end', False, f'{page.url}: {str(e)[:500]}')
    check('no errors in the browser', not problems, '\n        '.join([''] + problems[:15]))
    browser.close()

print(f'{BASE}: ' + ('all passed' if not failures else f'{len(failures)} failed'))
sys.exit(bool(failures))
