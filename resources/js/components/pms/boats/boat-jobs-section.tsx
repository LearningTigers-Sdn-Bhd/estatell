import { Wrench } from 'lucide-react';
import { EmptyState } from '@/components/pms/empty-state';
import { RunJobsSection } from '@/components/pms/run-jobs-section';
import { done as setDone } from '@/routes/boats/jobs';

export { jobName } from '@/components/pms/run-jobs-section';

type Job = App.Data.Boats.BoatJobData;

/** "MV Sand Bay 2 · Razak (in charge), Din", or "No boat or crew set". */
export function jobCrewText(job: Job): string {
    const crew = [
        job.inCharge ? `${job.inCharge} (in charge)` : null,
        ...job.assistants,
    ]
        .filter(Boolean)
        .join(', ');

    if (job.boat === null && crew === '') {
        return 'No boat or crew set';
    }

    return [job.boat ?? 'No boat', crew || null].filter(Boolean).join(' · ');
}

/**
 * The Boat jobs group of the Boat Trips board: boats and crew going out without guests, by time. It always shows, with an
 * empty state when the date has no job. See docs/24-transportation/08-boat-trips-board.md#boat-jobs-group.
 */
export function BoatJobsSection(props: {
    jobs: Job[];
    alignWithTicks: boolean;
    canTick: boolean;
    canManage: boolean;
    onEdit: (job: Job) => void;
    onDelete: (job: Job) => void;
}) {
    return (
        <RunJobsSection
            {...props}
            title="Boat jobs"
            crewHeader="Boat and crew"
            crewText={jobCrewText}
            doneUrl={(job) => setDone.url({ sailing: job.id })}
            empty={
                <EmptyState
                    icon={Wrench}
                    title="No boat jobs."
                    description="Add a diesel, linen, supplies, staff or maintenance run with Trip or job."
                />
            }
        />
    );
}
