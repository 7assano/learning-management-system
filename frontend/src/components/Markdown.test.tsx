import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, expect, test, vi } from 'vitest';

import { Markdown } from '@/components/Markdown';

const show = (text: string) => render(<Markdown text={text} />).container;

/** Names of elements and attributes that the page should never have. */
function dangers(container: HTMLElement): string[] {
  return [...container.querySelectorAll('*')].flatMap((element) => [
    ...(/^(script|iframe|object|embed|style|form|svg|math|base|link|meta)$/i.test(
      element.tagName,
    )
      ? [element.tagName]
      : []),
    ...element
      .getAttributeNames()
      .filter((name) => /^(on|style$|srcdoc$)/.test(name)),
  ]);
}

afterEach(() => {
  vi.restoreAllMocks();
});

test('shows the usual formatting', () => {
  const page = show(
    [
      '# عنوان',
      'نص **غامق** و*مائل* و~~محذوف~~ و`code`',
      '- عنصر',
      '3. ثالث',
      '> اقتباس',
      '```php\necho 1;\n```',
    ].join('\n\n'),
  );

  expect(
    screen.getByRole('heading', { level: 2, name: 'عنوان' }),
  ).toBeVisible();
  expect(screen.getByText('غامق').tagName).toBe('STRONG');
  expect(screen.getByText('مائل').tagName).toBe('EM');
  expect(screen.getByText('محذوف').tagName).toBe('DEL');
  expect(page.querySelector('ul li')).toHaveTextContent('عنصر');
  expect(page.querySelector('ol')).toHaveAttribute('start', '3');
  expect(page.querySelector('blockquote')).toHaveTextContent('اقتباس');
  expect(
    within(screen.getByRole('region', { name: 'مقطع برمجي' })).getByText(
      'echo 1;',
    ),
  ).toBeVisible();
});

test('never has a heading of the first level, and at most the sixth', () => {
  show('# 1\n\n## 2\n\n### 3\n\n#### 4\n\n##### 5\n\n###### 6');

  expect(
    screen.getAllByRole('heading').map((heading) => heading.tagName),
  ).toEqual(['H2', 'H3', 'H4', 'H5', 'H6', 'H6']);
});

test('tables and code can be scrolled with the keyboard', () => {
  show('| أ | ب |\n|---|---|\n| 1 | 2 |\n\n```\ncode\n```');

  const table = screen.getByRole('region', { name: 'جدول' });
  expect(table).toHaveAttribute('tabindex', '0');
  expect(within(table).getAllByRole('columnheader')).toHaveLength(2);
  const code = screen.getByRole('region', { name: 'مقطع برمجي' });
  expect(code).toHaveAttribute('tabindex', '0');
  // Otherwise long lines of code would start at their end.
  expect(code).toHaveAttribute('dir', 'ltr');
});

test('says which tasks are done', () => {
  show('- [x] أول\n- [ ] ثان');

  expect(screen.getByRole('checkbox', { name: 'مكتمل' })).toBeChecked();
  expect(screen.getByRole('checkbox', { name: 'غير مكتمل' })).toBeDisabled();
});

test('footnotes lead to their text and back', async () => {
  show('نص[^حاشية]\n\n[^حاشية]: الشرح');
  const reference = screen.getByRole('link', { name: '1' });
  expect(reference).toHaveAccessibleDescription('الحواشي');

  await userEvent.click(reference);
  const note = screen.getByText(/الشرح/).closest('li');
  expect(note).toHaveFocus();

  await userEvent.click(
    screen.getByRole('link', { name: 'العودة إلى موضع الحاشية 1' }),
  );
  expect(reference).toHaveFocus();
});

test.each([
  '<script>alert(1)</script>',
  '<img src=x onerror=alert(1)>',
  '<iframe src="https://evil.example"></iframe>',
  '<svg onload=alert(1)>',
  'نص <b onclick="alert(1)">داخل</b> سطر',
  '<style>body{display:none}</style>',
  '<form action="https://evil.example"><input name="password"></form>',
  '<a href="javascript:alert(1)">x</a>',
  '<!-- --><script>alert(1)</script>',
  '<details open ontoggle=alert(1)>',
])('shows HTML as text: %s', (html) => {
  const page = show(html);

  expect(dangers(page)).toEqual([]);
  expect(page.querySelector('img, a, b, input, details')).toBeNull();
  expect(page).toHaveTextContent(html.replace(/\s+/g, ' '));
});

test.each([
  'javascript:alert(1)',
  'JaVaScRiPt:alert(1)',
  'java&#10;script:alert(1)',
  'java&Tab;script:alert(1)',
  '&#106;avascript:alert(1)',
  '&#1;javascript:alert(1)',
  'javascript&colon;alert(1)',
  'data:text/html,<script>alert(1)</script>',
  'vbscript:msgbox(1)',
  'blob:https://evil.example/1',
  'file:///etc/passwd',
  '//evil.example',
  '/logout',
  'lessons/2',
  '?a=1',
  '#main',
  '#user-content-fn-1',
  '\\\\evil.example',
])('does not link to %s', (address) => {
  for (const text of [
    `[الرابط](<${address}>)`,
    `[الرابط][1]\n\n[1]: <${address}>`,
  ]) {
    const page = show(text);

    expect(page).toHaveTextContent('الرابط');
    expect(page.querySelector('a')).toBeNull();
  }
});

test.each([
  ['[موقع](https://example.com/a?b=1#c)', 'https://example.com/a?b=1#c'],
  ['[موقع](http://example.com)', 'http://example.com/'],
  ['https://example.com/auto', 'https://example.com/auto'],
])(
  'opens %s in a new window that knows nothing about this one',
  (text, url) => {
    show(text);

    const link = screen.getByRole('link', { name: /\(يفتح في نافذة جديدة\)$/ });
    expect(link).toHaveAttribute('href', url);
    expect(link).toHaveAttribute('target', '_blank');
    expect(link).toHaveAttribute('rel', 'noopener noreferrer');
  },
);

test('a mail address stays in this window', () => {
  show('[راسلنا](mailto:a@example.com)');

  const link = screen.getByRole('link', { name: 'راسلنا' });
  expect(link).toHaveAttribute('href', 'mailto:a@example.com');
  expect(link).not.toHaveAttribute('target');
});

test('a secure image does not tell the other site about this page', () => {
  show('![رسم](https://example.com/a.png "عنوان")');

  const image = screen.getByRole('img', { name: 'رسم' });
  expect(image).toHaveAttribute('src', 'https://example.com/a.png');
  expect(image).toHaveAttribute('referrerpolicy', 'no-referrer');
  expect(image).toHaveAttribute('loading', 'lazy');
});

test.each([
  'http://example.com/a.png',
  '//example.com/a.png',
  '/api/v1/auth/me',
  'data:image/svg+xml,<svg onload=alert(1)>',
  'javascript:alert(1)',
])('shows only the description of the image %s', (address) => {
  const page = show(`![وصف الصورة](<${address}>)`);

  expect(page.querySelector('img')).toBeNull();
  expect(page).toHaveTextContent('وصف الصورة');
});

test('text that is too deep to show leaves the page and the next text alone', () => {
  vi.spyOn(console, 'error').mockImplementation(() => {});
  const { rerender } = render(
    <>
      <p>الصفحة</p>
      <Markdown text={'> '.repeat(3_000)} />
    </>,
  );

  expect(screen.getByText('الصفحة')).toBeVisible();
  expect(screen.getByRole('alert')).toHaveTextContent('تعذّر عرض محتوى');

  rerender(
    <>
      <p>الصفحة</p>
      <Markdown text="نص عادي" />
    </>,
  );
  expect(screen.getByText('نص عادي')).toBeVisible();
  expect(screen.queryByRole('alert')).toBeNull();
}, 20_000);
