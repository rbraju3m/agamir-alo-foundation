import { t, type Text } from './i18n';

type FormLike<Data> = {
    data: Data;
    errors: Partial<Record<string, string>>;
    setData: (change: (data: Data) => Data) => void;
};
type NamesOf<Data, Kind> = { [Name in keyof Data]: Data[Name] extends Kind ? Name : never }[keyof Data] & string;

/** Connects a text box to a form: `<TextInput {...textField(form, 'name', 'Name')} />`. */
export function textField<Data extends object>(form: FormLike<Data>, name: NamesOf<Data, string>, label: Text) {
    return {
        label: t(label),
        value: form.data[name] as string,
        error: form.errors[name],
        onChange: (event: { currentTarget: { value: string } }) => {
            const { value } = event.currentTarget;
            form.setData((data) => ({ ...data, [name]: value }));
        },
    };
}

/** The same for a DateField. */
export function dateField<Data extends object>(form: FormLike<Data>, name: NamesOf<Data, string | null>, label: Text) {
    return {
        label: t(label),
        value: form.data[name] as string | null,
        error: form.errors[name],
        onChange: (value: string | null) => form.setData((data) => ({ ...data, [name]: value })),
    };
}
