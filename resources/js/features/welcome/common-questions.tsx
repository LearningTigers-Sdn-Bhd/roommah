import { Plus } from 'lucide-react';

const questions = [
    [
        'How do I join Roommah?',
        'Ask your property manager or account administrator for an invitation. Open the link in your email and follow the steps for your account. If the link has expired, ask for a new one.',
    ],
    [
        'Can my team have different access levels?',
        'Yes. Staff permissions control what each person can see and do at your property. For example, housekeeping staff can work from the room board without needing access to financial reports.',
    ],
    [
        'Can I work across properties?',
        'Yes. If you have access to more than one property, use the property switcher to move between them. Each property has its own reservations and business date.',
    ],
    [
        'Which booking channels can I connect?',
        'Channel availability depends on your Channex setup. Check the Channels page for active connections and eligible room and rate combinations, or ask platform support about a specific channel.',
    ],
    [
        'Is this where guests book a stay?',
        'No. Roommah is for the people running the property. Guests should use the property’s booking website or contact the property directly.',
    ],
];

export function CommonQuestions() {
    return (
        <section
            id="faq"
            className="horizon-wrap grid items-start gap-8 py-16 lg:grid-cols-[2fr_3fr] lg:gap-16 lg:py-28"
        >
            <div className="text-primary">
                <p className="horizon-label">FAQ</p>
                <h2 className="horizon-heading">Common questions</h2>
            </div>
            <div className="border-t">
                {questions.map(([question, answer]) => (
                    <details key={question} className="group border-b">
                        <summary className="flex cursor-pointer list-none items-center justify-between gap-5 py-6 text-lg font-semibold tracking-tight text-primary [&::-webkit-details-marker]:hidden">
                            {question}
                            <Plus
                                aria-hidden
                                className="size-5 shrink-0 group-open:rotate-45 motion-safe:transition-transform"
                            />
                        </summary>
                        <p className="max-w-prose pr-6 pb-6 leading-relaxed text-muted-foreground">
                            {answer}
                        </p>
                    </details>
                ))}
            </div>
        </section>
    );
}
