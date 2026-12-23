/** Everything that is different about one thing, one value per line. */
export function ChangeList({
    changes,
}: {
    changes: { label: string; text: string }[];
}) {
    return (
        <ul className="min-w-0 space-y-0.5">
            {changes.map(({ label, text }) => (
                <li key={label} className="break-words">
                    <span className="font-medium">{label}:</span> {text}
                </li>
            ))}
        </ul>
    );
}
