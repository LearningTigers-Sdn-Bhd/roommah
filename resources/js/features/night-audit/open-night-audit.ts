/** The sheet lives in the staff layout. Any control on the page opens it through this event. */
export const openNightAuditEvent = 'night-audit:open';

export const openNightAudit = () =>
    window.dispatchEvent(new Event(openNightAuditEvent));
