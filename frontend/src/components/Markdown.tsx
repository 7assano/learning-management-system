import { Component, memo, type MouseEvent, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import ReactMarkdown, { type Components } from 'react-markdown';
import remarkGfm from 'remark-gfm';

import { ExternalLink } from '@/components/ExternalLink';
import { FormAlert } from '@/components/FormAlert';
import { safeUrl } from '@/components/safeUrl';

const LINKS = ['https:', 'http:'];
const IMAGES = ['https:'];
const LINK =
  'rounded text-blue-700 underline underline-offset-4 hover:text-blue-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700';

/** Everything else is left out. HTML in the text never becomes an element. */
const ELEMENTS = [
  ...['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'br', 'hr', 'blockquote'],
  ...['strong', 'em', 'del', 'sup', 'a', 'img', 'code', 'pre'],
  ...['ul', 'ol', 'li', 'input', 'section'],
  ...['table', 'thead', 'tbody', 'tr', 'th', 'td'],
];

/**
 * Each block follows the direction of its own text. Headings start one level
 * lower, because the page has its own first heading.
 */
const COMPONENTS: Components = {
  h1: ({ children }) => (
    <h2 dir="auto" className="mt-4 text-xl font-bold">
      {children}
    </h2>
  ),
  h2: ({ children, id }) => (
    <h3 id={id} dir="auto" className="mt-3 text-lg font-bold">
      {children}
    </h3>
  ),
  h3: ({ children }) => (
    <h4 dir="auto" className="mt-2 font-bold">
      {children}
    </h4>
  ),
  h4: ({ children }) => (
    <h5 dir="auto" className="font-bold">
      {children}
    </h5>
  ),
  h5: ({ children }) => (
    <h6 dir="auto" className="font-bold">
      {children}
    </h6>
  ),
  h6: ({ children }) => (
    <h6 dir="auto" className="font-bold">
      {children}
    </h6>
  ),
  p: ({ children }) => <p dir="auto">{children}</p>,
  hr: () => <hr className="border-slate-300" />,
  blockquote: ({ children }) => (
    <blockquote
      dir="auto"
      className="flex flex-col gap-3 border-s-4 border-slate-300 ps-4 text-slate-700"
    >
      {children}
    </blockquote>
  ),
  ul: ({ children }) => (
    <ul dir="auto" className="flex list-disc flex-col gap-1 ps-6">
      {children}
    </ul>
  ),
  ol: ({ children, start }) => (
    <ol
      dir="auto"
      start={start}
      className="flex list-decimal flex-col gap-1 ps-6"
    >
      {children}
    </ol>
  ),
  // Only footnotes have an ID. The focus moves to them.
  li: ({ children, id }) => (
    <li id={id} tabIndex={id ? -1 : undefined}>
      {children}
    </li>
  ),
  input: ({ checked }) => <TaskMark isDone={checked ?? false} />,
  a: ({ href, children, ...props }) => {
    // Only the footnotes themselves have these, never a link in the text.
    if ('data-footnote-ref' in props || 'data-footnote-backref' in props) {
      return (
        <a
          id={props.id}
          href={href}
          aria-label={props['aria-label']}
          aria-describedby={props['aria-describedby']}
          onClick={goToFootnote}
          className={LINK}
        >
          {children}
        </a>
      );
    }

    const url = safeUrl(href, LINKS);

    if (url) {
      return <ExternalLink href={url}>{children}</ExternalLink>;
    }

    const mail = safeUrl(href, ['mailto:']);

    return mail ? (
      <a href={mail} className={LINK}>
        {children}
      </a>
    ) : (
      children
    );
  },
  img: ({ src, alt }) => {
    const url = safeUrl(src, IMAGES);

    return url ? (
      <img
        src={url}
        alt={alt}
        loading="lazy"
        referrerPolicy="no-referrer"
        className="inline-block h-auto max-w-full rounded-lg"
      />
    ) : (
      alt
    );
  },
  code: ({ children }) => (
    <code dir="ltr" className="font-mono text-sm">
      {children}
    </code>
  ),
  pre: ({ children }) => (
    <Scrollable label="markdown.code" dir="ltr">
      <pre className="w-max min-w-full rounded-lg bg-slate-900 p-4 text-start text-slate-50">
        {children}
      </pre>
    </Scrollable>
  ),
  table: ({ children }) => (
    <Scrollable label="markdown.table">
      <table className="border-collapse">{children}</table>
    </Scrollable>
  ),
  th: ({ children }) => (
    <th
      dir="auto"
      className="border border-slate-300 bg-slate-100 px-3 py-2 text-start"
    >
      {children}
    </th>
  ),
  td: ({ children }) => (
    <td dir="auto" className="border border-slate-300 px-3 py-2 text-start">
      {children}
    </td>
  ),
};

/** Moves the focus too. The router would undo the jump of a normal link. */
function goToFootnote(event: MouseEvent<HTMLAnchorElement>) {
  event.preventDefault();
  document.getElementById(event.currentTarget.hash.slice(1))?.focus();
}

function TaskMark({ isDone }: { isDone: boolean }) {
  const { t } = useTranslation();

  return (
    <input
      type="checkbox"
      disabled
      checked={isDone}
      aria-label={t(isDone ? 'markdown.done' : 'markdown.notDone')}
    />
  );
}

/** Wide content scrolls here, also with the keyboard, instead of the page. */
function Scrollable({
  label,
  dir,
  children,
}: {
  label: 'markdown.code' | 'markdown.table';
  /** Decides at which end the scrolling starts. */
  dir?: 'ltr';
  children: ReactNode;
}) {
  const { t } = useTranslation();

  return (
    <div
      role="region"
      dir={dir}
      aria-label={t(label)}
      tabIndex={0}
      className="max-w-full overflow-x-auto rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700"
    >
      {children}
    </div>
  );
}

/**
 * Shows Markdown that users wrote. This is the only place for it: never add a
 * plugin that turns HTML in the text into elements.
 */
export const Markdown = memo(function Markdown({ text }: { text: string }) {
  const { t } = useTranslation();

  return (
    // The key gives a new text a new chance.
    <RenderBoundary key={text} fallback={t('markdown.failed')}>
      <div className="flex flex-col gap-4 leading-relaxed wrap-anywhere">
        <ReactMarkdown
          remarkPlugins={[[remarkGfm, { singleTilde: false }]]}
          remarkRehypeOptions={{
            footnoteLabel: t('markdown.footnotes'),
            footnoteBackLabel: (index) =>
              t('markdown.footnoteBack', { number: index + 1 }),
          }}
          allowedElements={ELEMENTS}
          // The components above check each address, more strictly than this
          // library does by default.
          urlTransform={(url) => url}
          components={COMPONENTS}
        >
          {text}
        </ReactMarkdown>
      </div>
    </RenderBoundary>
  );
});

/** Extremely nested text can be too much to render. The page must survive it. */
class RenderBoundary extends Component<
  { fallback: string; children: ReactNode },
  { hasFailed: boolean }
> {
  state = { hasFailed: false };

  static getDerivedStateFromError() {
    return { hasFailed: true };
  }

  render() {
    return this.state.hasFailed ? (
      <FormAlert>{this.props.fallback}</FormAlert>
    ) : (
      this.props.children
    );
  }
}
