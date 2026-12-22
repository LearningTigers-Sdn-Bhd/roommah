# Roommah design guide

Read this before designing, changing or reviewing a user interface. Follow [the frontend plan](docs/frontend-plan.md) for code placement and [AGENTS.md](AGENTS.md) for project checks.

## Start with someone using Roommah for the first time

Before choosing components, name the person, their task and what they need to see to know it worked. Walk the flow as a guest or a new staff member who has never used hotel software. Assume they know their goal and have no training in automation.

- A guest booking a stay should see the property, dates, total, currency and cancellation terms before confirming. Afterward, show the outcome and how to find the booking again.
- A new owner should know what is missing, who acts next and whether guests can see the listing. Explain what happens automatically and what still needs approval. Never promise a timeline the system cannot guarantee.
- A returning receptionist should be able to find a record and act without reading onboarding copy each time. Keep guidance near the decision it helps with.
- Use familiar words and specific verbs. Prefer “Add property” to “Create entity”. Use the same label in instructions, buttons and confirmations. Explain specialist terms on first use. Keep essential instructions visible on touch screens.

## Make the next step obvious

- Use the shared Dialog for forms and AlertDialog for confirmations. Use DialogHeader’s optional icon when it identifies the service. Keep the action in the title and explain the consequence in plain language. The shared footer supplies its own divider and padding.
- Right-align action buttons by default in page and section headers, forms, dialogs, and table rows. Put the primary action furthest right. Override this when the layout or task benefits from another placement, such as a back link, an inline control beside its field, or a full-width mobile action.

1. Give the page a clear title and one visually dominant action when there is a natural next step. Add a short description only if it helps someone decide what to do.
2. Ask for the minimum needed now. Label fields visibly, show an example for unusual formats and group related choices. Reveal advanced options when relevant.
3. Before sending invitations, charging money, publishing or removing data, show who or what is affected and the consequence. Prevent duplicate submissions. Keep the selected property and relevant dates visible.
4. Preserve valid input on failure. Explain what went wrong beside the field, how to fix it and where to retry. Confirm success in context. When permission is missing, explain the available next step without exposing private information.
5. Distinguish first use, no matches, loading and failure. For an empty directory, offer “Add property” when allowed. For no matches, keep the filters visible and offer “Reset filters”. A failed request must never look like zero records.

## Use space deliberately

- On operational pages, put the records close to the title, controls and filters. Start with 12–16 px between related sections and 36–40 px desktop controls. Adjust for content, zoom and touch. Preserve comfortable hit areas and readable type.
- Let tables use available width. Keep identity, status and frequent actions easy to scan. Use a comfortable reading width for forms and instructions. Empty space is useful when it separates tasks or makes a decision easier.
- Give every row-action column a visible, right-aligned **Actions** header.
- Avoid decorative banners, repeated introductions, nested cards, arbitrary gradients, redundant icons and summary tiles that repeat the table. Remove an element if it adds no information, action or useful grouping. Never invent metrics to fill space.
- Use existing theme tokens, typography and icons. Reserve strong color for selection, action and exceptions. Pair color with words or symbols. Check light and dark themes.
- On narrow screens, wrap controls in task order. Keep the most important columns visible and confine horizontal scrolling to the table. Never shrink text until it fits.

## Reuse with room for page decisions

**Hard rule: reuse an existing component before writing new markup.** Every page must look like the rest of Roommah. Look in `resources/js/components/app`, then `resources/js/components/ui`, then nearby features. Do not hand-build tabs, stat tiles, badges, cards, menus, empty states, filter rows or page headers that already exist. If one is close, extend it with a typed option. Create a new component only when nothing fits, and say why in the handoff report.

Search existing app components, UI primitives and nearby features before creating a file. Prefer a small extension to the closest component. Keep one-off business logic in the feature. Promote a pattern to shared code when another feature needs it.

- Shared components own common structure, accessible semantics, focus behavior and visual defaults. Pages own domain copy, data, routes, permissions and business decisions.
- Offer typed variants for recurring layouts, optional content for genuine differences and narrowly scoped style overrides. Merge caller classes last with `cn`. Keep existing defaults working. An override must preserve keyboard access, readable contrast and accessible names.
- Avoid page-name switches, copies of a component for minor spacing changes and combinations of flags for hypothetical future designs. If two flows have different behavior, share only the pieces they have in common.

### Reference implementation for status directories

See [OfficeTabs](resources/js/components/app/office-tabs.tsx) and [Properties](resources/js/pages/admin/properties/index.tsx).

- Use the segmented variant for a small set of related status views. Pair concise labels with recognizable icons and counts. Keep zero visible. Highlight a pending count only when work awaits attention. Use `className` and `itemClassName` for local adjustments.
- Use real links with a shareable status query and an accessible current state. Preserve search, other filters and sorting. Reset pagination when the view changes. Count all matching records before applying the status filter.
- Keep the match count and reset action together at the right of the desktop toolbar. Wrap them below on small screens. Avoid duplicating status in a dropdown.
- Animate only changes that help users follow the interface. Properties fades and resizes the results controls over 250 ms. Respect reduced motion, keep hidden controls out of keyboard navigation and allow immediate input during transitions.

### Reference implementation for room cards

See [Room view](resources/js/pages/front-desk/rooms.tsx) and [RoomCard](resources/js/features/front-desk/room-card.tsx).

- Use the same page shell as other staff pages (`max-w-7xl`, `px-4 py-6 sm:p-8`). Keep card gaps small (8 px) and let each group fill its row.
- Cards in one row share a height. Put frequent actions as icon buttons in the card header, each wrapped in `Hint` with an `aria-label`. Do not add a footer strip for them.
- A card with one status shows the full facts (stay dates, reference, guests, group). A card with two statuses stays compact.
- Use one toolbar row: joined date buttons, Today, filters, then grouping on the right. Group headings use a count pill and a divider on the same line.

## Check before handing off

- Complete the main task from an empty account without coaching. Repeat it with realistic records, long names, zero results and a recoverable error. Use demo data for previews.
- Check phone and desktop widths, enlarged text, keyboard navigation, visible focus and screen-reader labels. Verify dialogs return focus and that important actions work without hover.
- Test refresh, shared URLs, Back, Forward, rapid interactions and reset where relevant. Verify loading, success and restricted access with the right roles.
- When changing a shared component, check an existing caller with the default settings as well as the new variant. Report what was tested and what remains unverified.
