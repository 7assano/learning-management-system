import { expect, test } from 'vitest';

import { videoSource } from '@/features/courses/videoSource';

const ID = 'dQw4w9WgXcQ';
const YOUTUBE = `https://www.youtube-nocookie.com/embed/${ID}`;
const VIMEO = 'https://player.vimeo.com/video/76979871?dnt=1';

test.each([
  [`https://www.youtube.com/watch?v=${ID}`, YOUTUBE],
  [`https://youtube.com/watch?list=PL1&v=${ID}&t=30s`, YOUTUBE],
  [`https://m.youtube.com/watch?v=${ID}`, YOUTUBE],
  [`https://music.youtube.com/watch?v=${ID}`, YOUTUBE],
  [`https://YOUTU.BE/${ID}?si=abc`, YOUTUBE],
  [`https://www.youtube.com/embed/${ID}?autoplay=1`, YOUTUBE],
  [`https://www.youtube.com/shorts/${ID}`, YOUTUBE],
  [`https://www.youtube.com/live/${ID}`, YOUTUBE],
  [`https://www.youtube-nocookie.com/embed/${ID}`, YOUTUBE],
  ['https://vimeo.com/76979871', VIMEO],
  ['https://www.vimeo.com/76979871/', VIMEO],
  ['https://vimeo.com/76979871/ab12cd34ef', `${VIMEO}&h=ab12cd34ef`],
  ['https://player.vimeo.com/video/76979871', VIMEO],
  [
    'https://player.vimeo.com/video/76979871?h=ab12cd34ef&autoplay=1',
    `${VIMEO}&h=ab12cd34ef`,
  ],
])('plays %s', (link, player) => {
  expect(videoSource(link)?.player).toBe(player);
});

test.each([
  // Looks like one of the two sites, but is another one.
  `https://youtube.com.evil.example/watch?v=${ID}`,
  `https://evilyoutube.com/watch?v=${ID}`,
  `https://evil.example/youtube.com/watch?v=${ID}`,
  `https://evil.example/?u=https://www.youtube.com/watch?v=${ID}`,
  `https://www.youtube.com@evil.example/watch?v=${ID}`,
  `https://evil.example\\@www.youtube.com/watch?v=${ID}`,
  `https://www.youtube.com:8443/watch?v=${ID}`,
  `https://youtu.be.evil.example/${ID}`,
  'https://vimeo.com.evil.example/76979871',
  // The right site, but no video.
  'https://www.youtube.com/watch',
  'https://www.youtube.com/watch?v=short',
  `https://www.youtube.com/watch?v=${ID}x`,
  'https://www.youtube.com/watch?v=../../logout',
  'https://www.youtube.com/embed/videoseries?list=PL1',
  'https://www.youtube.com/embed/live_stream?channel=1',
  'https://www.youtube.com/@channel',
  `https://www.youtube.com/redirect?q=https://evil.example&v=${ID}`,
  'https://vimeo.com/channels/staffpicks',
  'https://vimeo.com/76979871/not-a-hash',
  'https://player.vimeo.com/video/76979871?h=1%26autoplay%3D1',
  // Other sites.
  'https://example.com/video.mp4',
])('only links to %s', (link) => {
  const source = videoSource(link);

  expect(source?.url).toBe(new URL(link).href);
  expect(source?.host).toBe(new URL(link).host);
  expect(source?.player).toBeUndefined();
});

test.each([
  null,
  '',
  'watch',
  '//youtube.com/watch',
  `http://www.youtube.com/watch?v=${ID}`,
  'javascript:alert(1)',
  'data:text/html,x',
])('refuses %s', (link) => {
  expect(videoSource(link)).toBeUndefined();
});
