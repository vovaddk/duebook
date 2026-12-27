/** Picks the word form for a number by the language's own rules and puts the number before it. */
export function plural<Form extends 'one' | 'few' | 'many' | 'other'>(
    tag: string,
    forms: Record<Form | 'other', string>,
) {
    const rules = new Intl.PluralRules(tag);

    return (count: number): string => {
        const form = rules.select(count) as Form;

        return `${count} ${forms[form] ?? forms.other}`;
    };
}
