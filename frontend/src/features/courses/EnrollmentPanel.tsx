import { type ReactNode, useEffect, useId, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useLocation } from 'react-router';

import { ApiError } from '@/api/ApiError';
import { Button } from '@/components/Button';
import { ErrorState } from '@/components/ErrorState';
import { FormAlert } from '@/components/FormAlert';
import { LoadingState } from '@/components/LoadingState';
import { TextLink } from '@/components/TextLink';
import { useFocusFallback } from '@/components/useFocusFallback';
import { returnHere } from '@/features/auth/authNavigation';
import { useSession } from '@/features/auth/session';
import type { useEnrollment } from '@/features/courses/useEnrollment';
import { errorMessage } from '@/locales/errorMessage';

interface EnrollmentPanelProps {
  enrollment: ReturnType<typeof useEnrollment>;
}

/** What this user can do about being enrolled in the course. */
export function EnrollmentPanel({ enrollment }: EnrollmentPanelProps) {
  const { t } = useTranslation();
  const session = useSession();
  const location = useLocation();
  const section = useRef<HTMLElement>(null);
  useFocusFallback(section);

  // The buttons here disappear when they are used, and the focus with them.
  const focusSection = () => {
    section.current?.focus({ preventScroll: true });
  };

  let content: ReactNode;

  if (session.data === null) {
    content = (
      <TextLink to="/login" state={returnHere(location)}>
        {t('enrollment.logIn')}
      </TextLink>
    );
  } else if (session.data === undefined) {
    content = session.error ? (
      <ErrorState
        error={session.error}
        onRetry={() => void session.refetch()}
      />
    ) : (
      <LoadingState />
    );
  } else if (!enrollment.isStudent) {
    content = <p>{t('enrollment.studentsOnly')}</p>;
  } else {
    content = (
      <StudentEnrollment
        key={session.data.id}
        enrollment={enrollment}
        focusSection={focusSection}
      />
    );
  }

  return (
    <section
      ref={section}
      tabIndex={-1}
      aria-labelledby="enrollment"
      className="flex flex-col items-start gap-4 rounded-lg border border-slate-200 bg-white p-4 outline-none"
    >
      <h2 id="enrollment" className="text-lg font-bold">
        {t('enrollment.title')}
      </h2>
      {content}
    </section>
  );
}

function StudentEnrollment({
  enrollment: { query, enrollment, isSending, error, change },
  focusSection,
}: EnrollmentPanelProps & { focusSection: () => void }) {
  const { t } = useTranslation();
  const [isConfirming, setIsConfirming] = useState(false);

  if (enrollment === undefined) {
    if (query.isFetching || !query.error) {
      return <LoadingState />;
    }

    return error instanceof ApiError && error.outcomeUnknown ? (
      <>
        <FormAlert>{errorMessage(error, t)}</FormAlert>
        <Button
          onClick={() => {
            focusSection();
            void query.refetch();
          }}
        >
          {t('enrollment.checkStatus')}
        </Button>
      </>
    ) : (
      <ErrorState error={query.error} onRetry={() => void query.refetch()} />
    );
  }

  const isActive = enrollment?.status === 'active';
  const isArchived = enrollment?.course.status === 'archived';

  function send(action: 'enroll' | 'cancel') {
    focusSection();
    setIsConfirming(false);
    void change(action);
  }

  return (
    <>
      {/* Always here, so that screen readers read a new status. */}
      <p role="status">
        {isSending
          ? t('states.sending')
          : isActive
            ? t(isArchived ? 'enrollment.activeArchived' : 'enrollment.active')
            : enrollment
              ? t(
                  isArchived
                    ? 'enrollment.cancelledArchived'
                    : 'enrollment.cancelled',
                )
              : t('enrollment.none')}
      </p>
      {isActive && enrollment.progress.total_lessons > 0 && (
        <p>
          {t('enrollment.progress', {
            completed: enrollment.progress.completed_lessons,
            total: enrollment.progress.total_lessons,
            percentage: enrollment.progress.percentage,
          })}
        </p>
      )}
      {error !== undefined && !isSending && (isActive || !isArchived) && (
        <FormAlert>{errorMessage(error, t)}</FormAlert>
      )}
      {isActive ? (
        isConfirming ? (
          <CancelQuestion
            isArchived={isArchived}
            onConfirm={() => {
              send('cancel');
            }}
            onKeep={() => {
              focusSection();
              setIsConfirming(false);
            }}
          />
        ) : (
          <Button
            variant="secondary"
            aria-disabled={isSending}
            onClick={() => {
              if (isSending) return;

              setIsConfirming(true);
            }}
          >
            {t('enrollment.cancel')}
          </Button>
        )
      ) : (
        !isArchived && (
          <Button
            aria-disabled={isSending}
            onClick={() => {
              send('enroll');
            }}
          >
            {t(enrollment ? 'enrollment.comeBack' : 'enrollment.enroll')}
          </Button>
        )
      )}
    </>
  );
}

interface CancelQuestionProps {
  isArchived: boolean;
  onConfirm: () => void;
  onKeep: () => void;
}

/** Takes the focus, so that screen readers read the question first. */
function CancelQuestion({
  isArchived,
  onConfirm,
  onKeep,
}: CancelQuestionProps) {
  const { t } = useTranslation();
  const questionId = useId();
  const group = useRef<HTMLDivElement>(null);

  useEffect(() => {
    group.current?.focus({ preventScroll: true });
  }, []);

  return (
    <div
      ref={group}
      role="group"
      tabIndex={-1}
      aria-labelledby={questionId}
      className="flex flex-col gap-3 outline-none"
    >
      <p id={questionId}>
        {t(isArchived ? 'enrollment.confirmArchived' : 'enrollment.confirm')}
      </p>
      <div className="flex flex-wrap gap-3">
        <Button variant="danger" onClick={onConfirm}>
          {t('enrollment.confirmCancel')}
        </Button>
        <Button variant="secondary" onClick={onKeep}>
          {t('enrollment.keep')}
        </Button>
      </div>
    </div>
  );
}
