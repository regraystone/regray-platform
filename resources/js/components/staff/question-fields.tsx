import { useState } from 'react';
import { Select } from '@/components/staff/select';
import { Field, inputClass } from '@/components/staff/ui';

export type Answer = { option_id: string; value: string };

export type SizeKind = 'diameter' | 'width_length';

export type Question = {
    id: number;
    slug: string;
    name: string;
    scope: 'stone' | 'project';
    type: 'choice' | 'text' | 'number' | 'boolean';
    allows_custom: boolean;
    custom_label: string | null;
    custom_hint: string | null;
    options: {
        id: number;
        name: string;
        description: string | null;
        kind: 'custom' | 'advisory' | 'stone' | null;
        size_kind: SizeKind | null;
        /** None: offered by every service that asks it. */
        service_ids: number[];
    }[];
    suggestions: { value: string; note: string | null }[];
};

export const SIZE_UNITS = ['cm', 'm', 'in', 'ft'];

/** The value of the select entry that opens the client's own answer. */
const OWN = '__own';

/** The questions a service asks about a project, as Regray's Inquire page asks them. */
export function QuestionFields({
    idPrefix,
    serviceId,
    questions,
    answers,
    errors,
    onChange,
}: {
    idPrefix: string;
    /** The service (or application) asking, which decides the choices offered. */
    serviceId: number;
    questions: (Question & { required: boolean })[];
    answers: Record<string, Answer>;
    errors: (questionId: number) => string | undefined;
    onChange: (answers: Record<string, Answer>) => void;
}) {
    const shape = questions.find((question) => question.slug === 'table_shape');
    const sizeKind =
        shape?.options.find(
            (option) => String(option.id) === answers[shape.id]?.option_id,
        )?.size_kind ?? null;

    return questions.map((question) => {
        const id = `${idPrefix}-${question.id}`;
        const answer = answers[question.id] ?? { option_id: '', value: '' };
        const set = (changes: Partial<Answer>) =>
            onChange({ ...answers, [question.id]: { ...answer, ...changes } });
        const options = question.options.filter(
            (option) =>
                option.service_ids.length === 0 ||
                option.service_ids.includes(serviceId),
        );
        const picked = options.find(
            (option) => String(option.id) === answer.option_id,
        );
        const shared = {
            id,
            required: question.required,
            'aria-invalid': !!errors(question.id),
        };

        return (
            <Field
                key={question.id}
                id={id}
                label={question.name}
                optional={!question.required}
                hint={picked?.description ?? undefined}
                error={errors(question.id)}
            >
                {question.type === 'choice' ? (
                    <Select
                        {...shared}
                        value={answer.option_id}
                        onChange={(event) =>
                            set({ option_id: event.target.value, value: '' })
                        }
                    >
                        <option value="" disabled={question.required}>
                            {question.required ? 'Pick one' : 'Not chosen yet'}
                        </option>
                        {options.map((option) => (
                            <option key={option.id} value={option.id}>
                                {option.name}
                            </option>
                        ))}
                    </Select>
                ) : question.type === 'boolean' ? (
                    <Select
                        {...shared}
                        value={answer.value}
                        onChange={(event) => set({ value: event.target.value })}
                    >
                        <option value="" disabled={question.required}>
                            {question.required ? 'Pick one' : 'Not chosen yet'}
                        </option>
                        <option value="1">Yes</option>
                        <option value="0">No</option>
                    </Select>
                ) : question.slug === 'size' && sizeKind === 'diameter' ? (
                    <Measurement
                        key="diameter"
                        id={id}
                        kind="diameter"
                        value={answer.value}
                        onChange={(value) => set({ value })}
                    />
                ) : (
                    <Suggested
                        key={sizeKind ?? 'free'}
                        {...shared}
                        question={question}
                        measured={question.slug === 'size' && !!sizeKind}
                        value={answer.value}
                        onChange={(value) => set({ value })}
                    />
                )}
                {picked?.kind === 'custom' && (
                    <textarea
                        rows={2}
                        required
                        maxLength={255}
                        aria-label={`Describe the ${question.name.toLowerCase()}`}
                        placeholder="Describe what they have in mind"
                        value={answer.value}
                        onChange={(event) => set({ value: event.target.value })}
                        aria-invalid={!!errors(question.id)}
                        className={inputClass}
                    />
                )}
            </Field>
        );
    });
}

/**
 * A number or text answer: one of the suggestions, or the client's own
 * through the question's own entry ("Custom number"), with its line under it.
 */
function Suggested({
    id,
    required,
    question,
    measured,
    value,
    onChange,
    ...rest
}: {
    id: string;
    required: boolean;
    question: Question;
    /** A table's size, typed as width x length. */
    measured: boolean;
    value: string;
    onChange: (value: string) => void;
    'aria-invalid': boolean;
}) {
    const listed = question.suggestions.some(
        (suggestion) => suggestion.value === value,
    );
    const [own, setOwn] = useState(value !== '' && !listed);
    const ownInput = measured ? (
        <Measurement
            id={question.suggestions.length > 0 ? `${id}-own` : id}
            kind="width_length"
            value={value}
            onChange={onChange}
        />
    ) : (
        <input
            id={question.suggestions.length > 0 ? `${id}-own` : id}
            type={question.type === 'number' ? 'number' : 'text'}
            min={question.type === 'number' ? 0 : undefined}
            step="any"
            maxLength={255}
            required={required}
            aria-label={
                question.suggestions.length > 0
                    ? `${question.name}, their own`
                    : undefined
            }
            value={value}
            onChange={(event) => onChange(event.target.value)}
            aria-invalid={rest['aria-invalid']}
            className={inputClass}
        />
    );

    if (question.suggestions.length === 0) {
        return ownInput;
    }

    return (
        <>
            <Select
                id={id}
                required={required}
                aria-invalid={rest['aria-invalid']}
                value={own ? OWN : listed ? value : ''}
                onChange={(event) => {
                    const next = event.target.value;
                    setOwn(next === OWN);
                    onChange(next === OWN ? '' : next);
                }}
            >
                <option value="" disabled={required}>
                    {required ? 'Pick one' : 'Not chosen yet'}
                </option>
                {question.suggestions.map((suggestion) => (
                    <option key={suggestion.value} value={suggestion.value}>
                        {suggestion.note
                            ? `${suggestion.value} – ${suggestion.note}`
                            : suggestion.value}
                    </option>
                ))}
                {question.allows_custom && (
                    <option value={OWN}>
                        {question.custom_label ?? 'Other'}
                    </option>
                )}
            </Select>
            {own && (
                <>
                    {ownInput}
                    {question.custom_hint && (
                        <p className="text-[13px] text-quiet">
                            {question.custom_hint}
                        </p>
                    )}
                </>
            )}
        </>
    );
}

/** "Ø 120 cm" or "120 x 80 cm", as Regray writes a table's size. */
function Measurement({
    id,
    kind,
    value,
    onChange,
}: {
    id: string;
    kind: SizeKind;
    value: string;
    onChange: (value: string) => void;
}) {
    const read =
        kind === 'diameter'
            ? /^Ø\s*([\d.]+)\s*(\w+)$/u.exec(value)
            : /^([\d.]+)\s*x\s*([\d.]+)\s*(\w+)$/.exec(value);
    const [parts, setParts] = useState(() =>
        kind === 'diameter'
            ? { first: read?.[1] ?? '', second: '', unit: read?.[2] ?? 'cm' }
            : {
                  first: read?.[1] ?? '',
                  second: read?.[2] ?? '',
                  unit: read?.[3] ?? 'cm',
              },
    );
    const change = (next: Partial<typeof parts>) => {
        const all = { ...parts, ...next };
        setParts(all);
        onChange(
            kind === 'diameter'
                ? all.first === ''
                    ? ''
                    : `Ø ${all.first} ${all.unit}`
                : all.first === '' || all.second === ''
                  ? ''
                  : `${all.first} x ${all.second} ${all.unit}`,
        );
    };
    const number = (name: 'first' | 'second', label: string, ownId: string) => (
        <input
            id={ownId}
            type="number"
            min={0}
            step="0.01"
            required
            aria-label={label}
            placeholder={label}
            value={parts[name]}
            onChange={(event) => change({ [name]: event.target.value })}
            className={inputClass}
        />
    );

    return (
        <div className="grid grid-cols-[1fr_1fr_88px] gap-2">
            {kind === 'diameter' ? (
                <span className="col-span-2">
                    {number('first', 'Diameter', id)}
                </span>
            ) : (
                <>
                    {number('first', 'Width', id)}
                    {number('second', 'Length', `${id}-length`)}
                </>
            )}
            <Select
                aria-label="Unit"
                value={parts.unit}
                onChange={(event) => change({ unit: event.target.value })}
            >
                {SIZE_UNITS.map((unit) => (
                    <option key={unit}>{unit}</option>
                ))}
            </Select>
        </div>
    );
}
