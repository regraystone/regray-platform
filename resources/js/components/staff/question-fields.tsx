import { Select } from '@/components/staff/select';
import { Field, inputClass } from '@/components/staff/ui';

export type Answer = { option_id: string; value: string };

export type Question = {
    id: number;
    name: string;
    type: 'choice' | 'text' | 'number' | 'boolean';
    hint: string | null;
    options: {
        id: number;
        name: string;
        description: string | null;
        is_custom: boolean;
    }[];
};

/** What the service asks about a project. */
export function QuestionFields({
    idPrefix,
    questions,
    answers,
    errors,
    onChange,
}: {
    idPrefix: string;
    questions: (Question & { required: boolean })[];
    answers: Record<string, Answer>;
    errors: (questionId: number) => string | undefined;
    onChange: (answers: Record<string, Answer>) => void;
}) {
    return questions.map((question) => {
        const id = `${idPrefix}-${question.id}`;
        const answer = answers[question.id] ?? { option_id: '', value: '' };
        const error = errors(question.id);
        const picked = question.options.find(
            (option) => String(option.id) === answer.option_id,
        );
        const set = (changes: Partial<Answer>) =>
            onChange({ ...answers, [question.id]: { ...answer, ...changes } });
        const isPicked =
            question.type === 'choice' || question.type === 'boolean';

        return (
            <Field
                key={question.id}
                id={id}
                label={question.name}
                optional={!question.required}
                hint={picked?.description ?? question.hint ?? undefined}
                error={error}
            >
                {isPicked ? (
                    <Select
                        id={id}
                        required={question.required}
                        value={
                            question.type === 'choice'
                                ? answer.option_id
                                : answer.value
                        }
                        onChange={(event) =>
                            set(
                                question.type === 'choice'
                                    ? {
                                          option_id: event.target.value,
                                          value: '',
                                      }
                                    : { value: event.target.value },
                            )
                        }
                        aria-invalid={!!error}
                    >
                        <option value="" disabled={question.required}>
                            {question.required ? 'Pick one' : 'Not chosen yet'}
                        </option>
                        {question.type === 'boolean' ? (
                            <>
                                <option value="1">Yes</option>
                                <option value="0">No</option>
                            </>
                        ) : (
                            question.options.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.name}
                                </option>
                            ))
                        )}
                    </Select>
                ) : (
                    <input
                        id={id}
                        type={question.type === 'number' ? 'number' : 'text'}
                        min={question.type === 'number' ? 1 : undefined}
                        maxLength={500}
                        required={question.required}
                        value={answer.value}
                        onChange={(event) => set({ value: event.target.value })}
                        aria-invalid={!!error}
                        className={inputClass}
                    />
                )}
                {picked?.is_custom && (
                    <textarea
                        rows={2}
                        required
                        maxLength={500}
                        aria-label={`Describe the ${question.name.toLowerCase()}`}
                        placeholder="Describe what they want"
                        value={answer.value}
                        onChange={(event) => set({ value: event.target.value })}
                        aria-invalid={!!error}
                        className={inputClass}
                    />
                )}
            </Field>
        );
    });
}
