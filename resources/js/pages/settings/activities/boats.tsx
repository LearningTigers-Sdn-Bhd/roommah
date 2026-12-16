import { Resources } from '@/features/facilities/resource';
export default function Index({
    boats,
}: {
    boats: App.Data.Facilities.FacilityBoatData[];
}) {
    return <Resources kind="boats" rows={boats} />;
}
