import LifecycleCalendar from '@/components/lifecycle-calendar-editor';
import type { CalendarSubject } from '@/components/lifecycle-calendar-editor';

type Props = {
    culture: CalendarSubject;
    canEdit: boolean;
    importDraft: {
        lignes: NonNullable<CalendarSubject['calendrier']>;
        duree: number;
    } | null;
    plantationsCount: number;
};

export default function CultureCalendar({
    culture,
    canEdit,
    importDraft,
    plantationsCount,
}: Props) {
    return (
        <LifecycleCalendar
            subject={culture}
            context="culture"
            canEdit={canEdit}
            importDraft={importDraft}
            subjectsCount={plantationsCount}
        />
    );
}
