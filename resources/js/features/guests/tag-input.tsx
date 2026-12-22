import { X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

/** Type a tag and press Enter. Existing tags are suggested; a new name creates the tag on save. */
export function TagInput({
    value,
    suggestions,
    onChange,
    invalid,
}: {
    value: string[];
    suggestions: string[];
    onChange: (tags: string[]) => void;
    invalid?: boolean;
}) {
    const [text, setText] = useState('');
    function add() {
        const tag = text.trim();
        if (
            tag &&
            !value.some((one) => one.toLowerCase() === tag.toLowerCase())
        )
            onChange([...value, tag]);
        setText('');
    }

    return (
        <div className="grid gap-2">
            {value.length > 0 && (
                <ul aria-label="Selected tags" className="flex flex-wrap gap-1">
                    {value.map((tag) => (
                        <li key={tag}>
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                aria-label={'Remove tag ' + tag}
                                onClick={() =>
                                    onChange(value.filter((one) => one !== tag))
                                }
                            >
                                {tag} <X />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex gap-2">
                <Input
                    aria-label="New tag"
                    list="guest-tags"
                    maxLength={50}
                    placeholder="e.g. Corporate"
                    aria-invalid={invalid}
                    value={text}
                    onChange={(event) => setText(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key !== 'Enter') return;
                        event.preventDefault();
                        add();
                    }}
                />
                <Button type="button" variant="outline" onClick={add}>
                    Add tag
                </Button>
            </div>
            <datalist id="guest-tags">
                {suggestions.map((tag) => (
                    <option key={tag} value={tag} />
                ))}
            </datalist>
        </div>
    );
}
