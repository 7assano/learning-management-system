/**
 * The address in its full form, or undefined when it is not one of these
 * protocols. Relative addresses are refused too: written by users, they would
 * lead into this site.
 */
export function safeUrl(
  value: string | null | undefined,
  protocols: readonly string[],
): string | undefined {
  if (!value || !URL.canParse(value)) {
    return undefined;
  }

  const url = new URL(value);

  return protocols.includes(url.protocol) ? url.href : undefined;
}
