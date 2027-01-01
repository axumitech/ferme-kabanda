import LifecycleCalendar from '@/components/lifecycle-calendar-editor';
import type { CalendarSubject } from '@/components/lifecycle-calendar-editor';

type Props = {
    plan: CalendarSubject;
    canEdit: boolean;
    importDraft: {
        lignes: NonNullable<CalendarSubject['calendrier']>;
        duree: number;
    } | null;
    animalsCount: number;
};

export default function AnimalCalendar({
    plan,
    canEdit,
    importDraft,
    animalsCount,
}: Props) {
    return (
        <LifecycleCalendar
            subject={plan}
            context="animal"
            canEdit={canEdit}
            importDraft={importDraft}
            subjectsCount={animalsCount}
        />
    );
}
