import { X } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';

/**
 * Words or phrases as chips. Enter adds what is typed, and so does leaving the field, so a word is never lost on Save.
 */
export function AiTestWordInput({
    id,
    value,
    onChange,
    placeholder,
    invalid,
}: {
    id: string;
    value: string[];
    onChange: (value: string[]) => void;
    placeholder: string;
    invalid?: boolean;
}) {
    const [typed, setTyped] = useState('');

    function add() {
        const word = typed.trim();

        setTyped('');

        if (word !== '' && !value.includes(word)) {
            onChange([...value, word]);
        }
    }

    return (
        <div className="flex flex-col gap-2">
            <Input
                id={id}
                value={typed}
                maxLength={255}
                placeholder={placeholder}
                aria-invalid={invalid}
                onChange={(event) => setTyped(event.target.value)}
                onBlur={add}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        add();
                    }
                }}
            />
            {value.length > 0 && (
                <ul className="flex flex-wrap gap-1.5">
                    {value.map((word) => (
                        <li key={word}>
                            <Badge variant="secondary">
                                {word}
                                <button
                                    type="button"
                                    aria-label={`Remove ${word}`}
                                    className="cursor-pointer rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    onClick={() =>
                                        onChange(
                                            value.filter(
                                                (item) => item !== word,
                                            ),
                                        )
                                    }
                                >
                                    <X className="size-3" />
                                </button>
                            </Badge>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
