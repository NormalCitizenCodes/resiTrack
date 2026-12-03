import type { ComponentProps, ReactNode } from 'react';
import { useState } from 'react';
import { AddressPicker, emptyAddress } from '@/components/address-picker';
import type { AddressValue } from '@/components/address-picker';
import { DatePartsField } from '@/components/date-parts-field';
import InputError from '@/components/input-error';
import { RequiredMark } from '@/components/required-mark';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { INCOME_FLOORS, incomeFloor, incomeLabel } from '@/lib/income';
import type { Translate } from '@/lib/translations';
import { cn } from '@/lib/utils';

/*
 * The parts of RBI Form B that staff (components/resident-form.tsx) and a resident registering
 * online (pages/registration-form.tsx) fill in alike, so the two never drift apart. What only one
 * of them has (the record searches, the portal account, the uploads) stays in its own file.
 */

/** The address picker's four codes, street and zip live in the form as flat `<prefix>_...` fields. */
export type Prefix = 'address' | 'birth' | 'previous';

export type ResidentFieldValues = {
    philsys_card_no: string;
    last_name: string;
    first_name: string;
    middle_name: string;
    suffix: string;
    date_of_birth: string;
    place_of_birth: string;
    sex: string;
    civil_status: string;
    religion: string;
    citizenship: string;
    contact_number: string;
    address: string;
    previous_address: string;
    residency_start_date: string;
    occupation: string;
    employment_status: string;
    education_level: string;
    education_status: string;
    monthly_income: string;
    is_pwd: boolean;
    is_solo_parent: boolean;
    is_pregnant: boolean;
    pregnancy_expected_month: string;
};

type Values = ResidentFieldValues & Record<string, unknown>;

export type FieldsProps = {
    data: Values;
    /** Merges the given fields into the form. */
    update: (fields: Record<string, string | boolean>) => void;
    errors: Partial<Record<string, string>>;
    t: Translate;
};

export type AddressDefaults = {
    region: string | null;
    province: string | null;
    city: string | null;
    barangay: string | null;
};

export const toAddress = (defaults?: AddressDefaults | null): AddressValue => ({
    ...emptyAddress,
    region: defaults?.region ?? '',
    province: defaults?.province ?? '',
    city: defaults?.city ?? '',
    barangay: defaults?.barangay ?? '',
});

export const readAddress = (
    data: Record<string, unknown>,
    prefix: Prefix,
): AddressValue => ({
    region: String(data[`${prefix}_region_code`] ?? ''),
    province: String(data[`${prefix}_province_code`] ?? ''),
    city: String(data[`${prefix}_city_code`] ?? ''),
    barangay: String(data[`${prefix}_barangay_code`] ?? ''),
    street: String(data[`${prefix}_street`] ?? ''),
    zip: String(data[`${prefix}_zip`] ?? ''),
});

export const flattenAddress = (
    prefix: Prefix,
    value: AddressValue,
): Record<string, string> => ({
    [`${prefix}_region_code`]: value.region,
    [`${prefix}_province_code`]: value.province,
    [`${prefix}_city_code`]: value.city,
    [`${prefix}_barangay_code`]: value.barangay,
    [`${prefix}_street`]: value.street,
    [`${prefix}_zip`]: value.zip,
});

export function Field({
    id,
    label,
    required,
    error,
    className,
    children,
    t,
}: {
    /** The input's id, so the label names it. */
    id?: string;
    label: string;
    required?: boolean;
    /** The reader's language, for the "Required" word. */
    t?: Translate;
    error?: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        // min-w-0 lets a long value (a household with a long address) shrink to the column instead of pushing past the card.
        <div className={cn('min-w-0', className)}>
            <Label htmlFor={id} className="mb-1.5 block">
                {label} {required && <RequiredMark t={t} />}
            </Label>
            {children}
            <InputError message={error} className="mt-1" />
        </div>
    );
}

export function SelectField({
    id,
    value,
    onChange,
    options,
    placeholder,
}: {
    id?: string;
    value: string;
    onChange: (v: string) => void;
    options: { value: string; label: string }[];
    placeholder: string;
}) {
    return (
        <Select value={value || undefined} onValueChange={onChange}>
            <SelectTrigger id={id} className="w-full min-w-0">
                <SelectValue placeholder={placeholder} />
            </SelectTrigger>
            <SelectContent>
                {options.map((o) => (
                    <SelectItem key={o.value} value={o.value}>
                        {o.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

/**
 * Monthly income as a range (lib/income.ts): the form keeps where the range starts, and an older
 * exact amount shows as the range it falls in.
 */
export function IncomeField({
    id,
    label,
    value,
    onChange,
    error,
    t,
    className,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    t: Translate;
    className?: string;
}) {
    const floor = incomeFloor(value);

    return (
        <Field id={id} label={label} error={error} className={className}>
            <SelectField
                id={id}
                value={floor === null ? '' : String(floor)}
                onChange={(chosen) => onChange(chosen === 'none' ? '' : chosen)}
                options={[
                    ...INCOME_FLOORS.map((start) => ({
                        value: String(start),
                        label: incomeLabel(start, t) ?? '',
                    })),
                    { value: 'none', label: t('income.preferNot') },
                ]}
                placeholder={t('rbi.select')}
            />
            <p className="mt-1 text-xs text-muted-foreground">
                {t('income.hint')}
            </p>
        </Field>
    );
}

export function CheckboxField({
    id,
    label,
    checked,
    onChange,
}: {
    id?: string;
    label: string;
    checked: boolean;
    onChange: (v: boolean) => void;
}) {
    return (
        <label className="flex items-center gap-2 text-sm">
            <Checkbox
                id={id}
                checked={checked}
                onCheckedChange={(v) => onChange(v === true)}
            />
            {label}
        </label>
    );
}

export function FormCard({
    id,
    title,
    className,
    children,
}: {
    id: string;
    title: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <Card id={id} className="scroll-mt-40">
            <CardHeader>
                <CardTitle>{title}</CardTitle>
            </CardHeader>
            <CardContent className={className}>{children}</CardContent>
        </Card>
    );
}

const TEXT_WIDTH = 'grid gap-4 md:grid-cols-3';

/** One text box bound to a field of the form. */
export function TextField({
    name,
    label,
    required,
    data,
    update,
    errors,
    className,
    hint,
    type,
    min,
    max,
    step,
    placeholder,
    inputMode,
    maxLength,
    disabled,
    t,
}: FieldsProps & {
    name: string;
    label: string;
    required?: boolean;
    className?: string;
    hint?: string;
} & Pick<
        ComponentProps<'input'>,
        | 'type'
        | 'min'
        | 'max'
        | 'step'
        | 'placeholder'
        | 'inputMode'
        | 'maxLength'
        | 'disabled'
    >) {
    return (
        <Field
            id={name}
            label={label}
            required={required}
            error={errors[name]}
            className={className}
            t={t}
        >
            <Input
                id={name}
                type={type}
                min={min}
                max={max}
                step={step}
                placeholder={placeholder}
                inputMode={inputMode}
                maxLength={maxLength}
                disabled={disabled}
                value={String(data[name] ?? '')}
                onChange={(e) => update({ [name]: e.target.value })}
            />
            {hint && (
                <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
            )}
        </Field>
    );
}

/** One dropdown bound to a field of the form, its choices translated from `rbi.option.*`. */
export function ChoiceField({
    name,
    label,
    required,
    options,
    data,
    update,
    errors,
    t,
}: FieldsProps & {
    name: string;
    label: string;
    required?: boolean;
    options: string[];
}) {
    return (
        <Field
            id={name}
            label={label}
            required={required}
            error={errors[name]}
            t={t}
        >
            <SelectField
                id={name}
                value={String(data[name] ?? '')}
                onChange={(value) => update({ [name]: value })}
                options={options.map((value) => ({
                    value,
                    label: t(`rbi.option.${value}`),
                }))}
                placeholder={t('rbi.select')}
            />
        </Field>
    );
}

export function PersonalSection(props: FieldsProps) {
    const { data, update, errors, t } = props;

    return (
        <FormCard
            id="section-personal"
            title={t('rbi.sectionPersonal')}
            className={TEXT_WIDTH}
        >
            <TextField
                {...props}
                name="philsys_card_no"
                label={t('rbi.philsys')}
                placeholder="0000-0000-0000"
            />
            <TextField
                {...props}
                name="last_name"
                label={t('rbi.lastName')}
                required
            />
            <TextField
                {...props}
                name="first_name"
                label={t('rbi.firstName')}
                required
            />
            <TextField
                {...props}
                name="middle_name"
                label={t('rbi.middleName')}
            />
            <TextField
                {...props}
                name="suffix"
                label={t('rbi.suffix')}
                placeholder="Jr., Sr., III"
            />
            <DatePartsField
                name="date_of_birth"
                label={t('rbi.dateOfBirth')}
                required
                birthday
                value={String(data.date_of_birth ?? '')}
                onChange={(value) => update({ date_of_birth: value })}
                error={errors.date_of_birth}
                t={t}
                className="md:col-span-2"
            />
            <Field
                label={t('rbi.placeOfBirth')}
                error={errors.place_of_birth || errors.birth_city_code}
                className="md:col-span-3"
            >
                {data.place_of_birth && !data.birth_city_code && (
                    <p className="mb-2 text-xs text-muted-foreground">
                        {t('rbi.savedAs', { text: data.place_of_birth })}
                    </p>
                )}
                <AddressPicker
                    idPrefix="birth"
                    value={readAddress(data, 'birth')}
                    onChange={(value) => update(flattenAddress('birth', value))}
                    showBarangay={false}
                    showStreetAndZip={false}
                    t={t}
                />
            </Field>
            <ChoiceField
                {...props}
                name="sex"
                label={t('rbi.sex')}
                required
                options={['male', 'female']}
            />
            <ChoiceField
                {...props}
                name="civil_status"
                label={t('rbi.civilStatus')}
                required
                options={['single', 'married', 'widowed', 'separated']}
            />
            <TextField {...props} name="religion" label={t('rbi.religion')} />
            <TextField
                {...props}
                name="citizenship"
                label={t('rbi.citizenship')}
            />
        </FormCard>
    );
}

export function AddressSection({
    data,
    update,
    errors,
    t,
    hint,
    movedLabel,
    residencyHint,
}: FieldsProps & {
    hint?: string;
    movedLabel: string;
    residencyHint: string;
}) {
    const [hasPrevious, setHasPrevious] = useState(
        Boolean(data.previous_address || data.previous_city_code),
    );

    const togglePrevious = (on: boolean) => {
        setHasPrevious(on);

        if (!on) {
            update({
                ...flattenAddress('previous', emptyAddress),
                previous_address: '',
            });
        }
    };

    return (
        <FormCard
            id="section-address"
            title={t('rbi.sectionAddress')}
            className="space-y-4"
        >
            {hint && <p className="text-sm text-muted-foreground">{hint}</p>}
            {data.address && !data.address_city_code && (
                <p className="text-xs text-muted-foreground">
                    {t('rbi.savedAs', { text: data.address })}
                </p>
            )}
            <AddressPicker
                idPrefix="address"
                value={readAddress(data, 'address')}
                onChange={(value) => update(flattenAddress('address', value))}
                error={
                    errors.address ||
                    errors.address_barangay_code ||
                    errors.address_city_code ||
                    errors.address_street ||
                    errors.address_zip
                }
                t={t}
            />

            <div className="max-w-sm">
                <DatePartsField
                    name="residency_start_date"
                    label={t('rbi.residencySince')}
                    value={String(data.residency_start_date ?? '')}
                    onChange={(value) =>
                        update({ residency_start_date: value })
                    }
                    error={errors.residency_start_date}
                    t={t}
                />
                <p className="mt-1 text-xs text-muted-foreground">
                    {residencyHint}
                </p>
            </div>

            <div className="border-t pt-4">
                <div className="flex items-center gap-3">
                    <Checkbox
                        id="has_previous"
                        checked={hasPrevious}
                        onCheckedChange={(checked) =>
                            togglePrevious(checked === true)
                        }
                    />
                    <Label htmlFor="has_previous">{movedLabel}</Label>
                </div>
                {hasPrevious && (
                    <div className="mt-4 space-y-3">
                        {data.previous_address && !data.previous_city_code && (
                            <p className="text-xs text-muted-foreground">
                                {t('rbi.savedAs', {
                                    text: data.previous_address,
                                })}
                            </p>
                        )}
                        <AddressPicker
                            idPrefix="previous"
                            value={readAddress(data, 'previous')}
                            onChange={(value) =>
                                update(flattenAddress('previous', value))
                            }
                            streetLabel={t('address.previousStreet')}
                            error={
                                errors.previous_city_code ||
                                errors.previous_street ||
                                errors.previous_zip
                            }
                            t={t}
                        />
                    </div>
                )}
            </div>
        </FormCard>
    );
}

/** `children` sit after the contact number: each form shows email and household its own way. */
export function ContactSection({
    children,
    ...props
}: FieldsProps & { children: ReactNode }) {
    const { data, update, errors, t } = props;

    return (
        <FormCard
            id="section-contact"
            title={t('rbi.sectionContact')}
            className={TEXT_WIDTH}
        >
            <TextField
                {...props}
                name="contact_number"
                label={t('rbi.contactNumber')}
                placeholder="09XXXXXXXXX"
                inputMode="tel"
            />
            {children}
            {/* Work status first: someone without work skips the occupation, which is greyed out
                and emptied. Income stays open, since a pension or remittance still counts. */}
            <Field
                id="employment_status"
                label={t('rbi.employmentStatus')}
                error={errors.employment_status}
            >
                <SelectField
                    id="employment_status"
                    value={String(data.employment_status ?? '')}
                    onChange={(value) =>
                        update(
                            value === 'unemployed'
                                ? { employment_status: value, occupation: '' }
                                : { employment_status: value },
                        )
                    }
                    options={['employed', 'self_employed', 'unemployed'].map(
                        (value) => ({
                            value,
                            label: t(`rbi.option.${value}`),
                        }),
                    )}
                    placeholder={t('rbi.select')}
                />
            </Field>
            <TextField
                {...props}
                name="occupation"
                label={t('rbi.occupation')}
                disabled={data.employment_status === 'unemployed'}
                hint={
                    data.employment_status === 'unemployed'
                        ? t('rbi.occupationNotNeeded')
                        : undefined
                }
            />
            <IncomeField
                id="monthly_income"
                label={t('rbi.monthlyIncome')}
                value={String(data.monthly_income ?? '')}
                onChange={(value) => update({ monthly_income: value })}
                error={errors.monthly_income}
                t={t}
            />
            <ChoiceField
                {...props}
                name="education_level"
                label={t('rbi.educationLevel')}
                options={[
                    'none',
                    'elementary',
                    'highschool',
                    'vocational',
                    'college',
                ]}
            />
            <ChoiceField
                {...props}
                name="education_status"
                label={t('rbi.educationStatus')}
                options={['enrolled', 'not_enrolled', 'graduated']}
            />
        </FormCard>
    );
}

export function SectorsSection({
    hint,
    ...props
}: FieldsProps & { hint: string }) {
    const { data, update, errors, t } = props;

    return (
        <FormCard
            id="section-sectors"
            title={t('rbi.sectionSectors')}
            className="space-y-3"
        >
            <p className="text-sm text-muted-foreground">{hint}</p>
            <div className="flex flex-wrap gap-6">
                <CheckboxField
                    id="is_pwd"
                    label={t('rbi.isPwd')}
                    checked={data.is_pwd}
                    onChange={(v) => update({ is_pwd: v })}
                />
                <CheckboxField
                    id="is_solo_parent"
                    label={t('rbi.isSoloParent')}
                    checked={data.is_solo_parent}
                    onChange={(v) => update({ is_solo_parent: v })}
                />
                <CheckboxField
                    id="is_pregnant"
                    label={t('rbi.isPregnant')}
                    checked={data.is_pregnant}
                    onChange={(v) => update({ is_pregnant: v })}
                />
            </div>
            <InputError message={errors.is_pregnant} />
            {data.is_pregnant && (
                <div className="max-w-xs">
                    <TextField
                        {...props}
                        name="pregnancy_expected_month"
                        label={t('rbi.expectedMonth')}
                        required
                        type="month"
                    />
                    <p className="mt-1 text-xs text-muted-foreground">
                        {t('rbi.pregnancyHint')}
                    </p>
                </div>
            )}
        </FormCard>
    );
}
