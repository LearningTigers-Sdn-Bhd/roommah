import { Resources } from '@/features/facilities/resource';
export default function Index({
    guides,
}: {
    guides: App.Data.Facilities.FacilityGuideData[];
}) {
    return <Resources kind="guides" rows={guides} />;
}
