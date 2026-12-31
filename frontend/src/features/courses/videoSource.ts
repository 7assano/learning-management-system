import { safeUrl } from '@/components/safeUrl';

export interface VideoSource {
  /** The page of the video, as the instructor entered it. */
  url: string;
  host: string;
  /** The address of a player that can be shown here. */
  player?: string;
}

const YOUTUBE = [
  'youtube.com',
  'www.youtube.com',
  'm.youtube.com',
  'music.youtube.com',
  'youtube-nocookie.com',
  'www.youtube-nocookie.com',
];
const VIMEO = ['vimeo.com', 'www.vimeo.com'];

/** These look like the ID of a video, but show a playlist or a channel. */
const NOT_VIDEOS = ['videoseries', 'live_stream'];

/** Undefined when the link is not a safe address. */
export function videoSource(link: string | null): VideoSource | undefined {
  const address = safeUrl(link, ['https:']);

  if (!address) {
    return undefined;
  }

  const url = new URL(address);

  return {
    url: address,
    host: url.host,
    player: youTubePlayer(url) ?? vimeoPlayer(url),
  };
}

/*
 * Only the ID of the video goes into the address of the player, never a part
 * of the link itself. The whole host must match: "youtube.com.example.com" is
 * another site.
 */

function youTubePlayer({
  host,
  pathname,
  searchParams,
}: URL): string | undefined {
  const [first, second] = pathname.split('/').filter(Boolean);
  let id: string | null | undefined;

  if (host === 'youtu.be') {
    id = first;
  } else if (YOUTUBE.includes(host)) {
    id =
      first === 'watch'
        ? searchParams.get('v')
        : ['embed', 'shorts', 'live'].includes(first ?? '')
          ? second
          : undefined;
  }

  return id && /^[\w-]{11}$/.test(id) && !NOT_VIDEOS.includes(id)
    ? `https://www.youtube-nocookie.com/embed/${id}`
    : undefined;
}

function vimeoPlayer({
  host,
  pathname,
  searchParams,
}: URL): string | undefined {
  const parts = pathname.split('/').filter(Boolean);
  let id: string | undefined;
  let hash: string | null | undefined;

  if (VIMEO.includes(host) && parts.length <= 2) {
    [id, hash] = parts;
  } else if (host === 'player.vimeo.com' && parts[0] === 'video') {
    id = parts[1];
    hash = searchParams.get('h');
  }

  if (!id || !/^\d+$/.test(id) || (hash && !/^[\da-f]+$/i.test(hash))) {
    return undefined;
  }

  // Unlisted videos need the hash. "dnt" asks Vimeo not to track the viewer.
  return `https://player.vimeo.com/video/${id}?dnt=1${hash ? `&h=${hash}` : ''}`;
}
