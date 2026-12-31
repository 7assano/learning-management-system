import { useTranslation } from 'react-i18next';

import { ExternalLink } from '@/components/ExternalLink';
import { videoSource } from '@/features/courses/videoSource';

interface LessonVideoProps {
  link: string | null;
  title: string;
}

export function LessonVideo({ link, title }: LessonVideoProps) {
  const { t } = useTranslation();
  const video = videoSource(link);

  if (!video) {
    return <p>{t('lesson.noVideo')}</p>;
  }

  return (
    <div className="flex flex-col gap-3">
      {video.player && (
        <iframe
          src={video.player}
          title={t('lesson.video', { title })}
          // The players need to know the site, or they refuse to play. They
          // learn only its name, not the page.
          referrerPolicy="strict-origin-when-cross-origin"
          // Cannot send this page somewhere else.
          sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-presentation"
          allow="fullscreen; encrypted-media; picture-in-picture"
          // YouTube does not allow players lower than 200 pixels.
          className="aspect-video min-h-50 w-full rounded-lg bg-black"
        />
      )}
      {/* The owner of a video can forbid players on other sites. */}
      <p>
        <ExternalLink href={video.url}>
          {t('lesson.openVideo')} <bdi>{video.host}</bdi>
        </ExternalLink>
      </p>
    </div>
  );
}
