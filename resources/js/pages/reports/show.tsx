import { ReportView } from '@/features/reports/report-view';
import type { Report, Tab } from '@/features/reports/types';
export default function Show(props: Report & { tabs: Tab[] }) {
    return <ReportView data={props} tabs={props.tabs} />;
}
