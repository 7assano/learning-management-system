export function lessonPath(slug: string, id: number): string {
  return `/courses/${encodeURIComponent(slug)}/lessons/${String(id)}`;
}
