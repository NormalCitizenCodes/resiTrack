import { Head, Link, useForm } from '@inertiajs/react';
import {
    CircleAlert,
    Clock,
    FileText,
    LogOut,
    Paperclip,
    Undo2,
    X,
} from 'lucide-react';
import type { FormEventHandler, ReactNode } from 'react';
import { AddressPicker, emptyAddress } from '@/components/address-picker';
import type { AddressValue } from '@/components/address-picker';
import AppLogoIcon from '@/components/app-logo-icon';
import InputError from '@/components/input-error';
import { LanguageSwitcher } from '@/components/language-switcher';
import type { AddressDefaults } from '@/components/resident-form';
import { Button } from '@/components/ui/button';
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
import { LanguageProvider, useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';

type DocumentType =
    'valid_id' | 'pwd_id' | 'solo_parent_id' | 'prenatal_record' | 'other';

type SentDocument = {
    id: number;
    type: DocumentType;
    label: string;
    original_name: string;
    size: number;
    url: string;
};

type Submission = {
    status: 'pending' | 'returned' | 'approved';
    data: Record<string, string | boolean | number | null>;
    review_note: string | null;
    submitted_at: string | null;
    documents: SentDocument[];
};

type Props = {
    account: { name: string; email: string | null };
    barangayName: string | null;
    submission: Submission | null;
    addressDefaults: AddressDefaults | null;
};

const DOCUMENT_ORDER: DocumentType[] = [
    'valid_id',
    'pwd_id',
    'solo_parent_id',
    'prenatal_record',
    'other',
];

// A claim needs its proof; the other two kinds are always shown.
const CLAIM_FOR_DOCUMENT: Partial<Record<DocumentType, keyof FormFields>> = {
    pwd_id: 'is_pwd',
    solo_parent_id: 'is_solo_parent',
    prenatal_record: 'is_pregnant',
};

const MAX_FILES: Record<DocumentType, number> = {
    valid_id: 2,
    pwd_id: 2,
    solo_parent_id: 2,
    prenatal_record: 2,
    other: 3,
};

type FormFields = {
    last_name: string;
    first_name: string;
    middle_name: string;
    suffix: string;
    date_of_birth: string;
    sex: string;
    civil_status: string;
    religion: string;
    citizenship: string;
    philsys_card_no: string;
    residency_start_date: string;
    contact_number: string;
    occupation: string;
    employment_status: string;
    monthly_income: string;
    education_level: string;
    education_status: string;
    is_pwd: boolean;
    is_solo_parent: boolean;
    is_pregnant: boolean;
    pregnancy_expected_month: string;
    address_region_code: string;
    address_province_code: string;
    address_city_code: string;
    address_barangay_code: string;
    address_street: string;
    address_zip: string;
    birth_region_code: string;
    birth_province_code: string;
    birth_city_code: string;
    birth_barangay_code: string;
    documents: Record<DocumentType, File[]>;
    remove_documents: number[];
};

const noFiles = (): FormFields['documents'] => ({
    valid_id: [],
    pwd_id: [],
    solo_parent_id: [],
    prenatal_record: [],
    other: [],
});

const text = (value: unknown): string =>
    value === null || value === undefined ? '' : String(value);

function initialFields(props: Props): FormFields {
    const saved = props.submission?.data ?? {};
    const [first, ...rest] = props.account.name.trim().split(/\s+/);
    const has = (key: string) => text(saved[key]) !== '';

    // A first visit starts on the resident's own barangay; a saved form shows what was saved.
    const home: AddressValue = has('address_city_code')
        ? {
              region: text(saved.address_region_code),
              province: text(saved.address_province_code),
              city: text(saved.address_city_code),
              barangay: text(saved.address_barangay_code),
              street: text(saved.address_street),
              zip: text(saved.address_zip),
          }
        : {
              ...emptyAddress,
              region: props.addressDefaults?.region ?? '',
              province: props.addressDefaults?.province ?? '',
              city: props.addressDefaults?.city ?? '',
              barangay: props.addressDefaults?.barangay ?? '',
          };

    return {
        last_name: has('last_name') ? text(saved.last_name) : rest.join(' '),
        first_name: has('first_name') ? text(saved.first_name) : (first ?? ''),
        middle_name: text(saved.middle_name),
        suffix: text(saved.suffix),
        date_of_birth: text(saved.date_of_birth).substring(0, 10),
        sex: text(saved.sex),
        civil_status: text(saved.civil_status),
        religion: text(saved.religion),
        citizenship: has('citizenship') ? text(saved.citizenship) : 'Filipino',
        philsys_card_no: text(saved.philsys_card_no),
        residency_start_date: text(saved.residency_start_date).substring(0, 10),
        contact_number: text(saved.contact_number),
        occupation: text(saved.occupation),
        employment_status: text(saved.employment_status),
        monthly_income: text(saved.monthly_income),
        education_level: text(saved.education_level),
        education_status: text(saved.education_status),
        is_pwd: Boolean(saved.is_pwd),
        is_solo_parent: Boolean(saved.is_solo_parent),
        is_pregnant: Boolean(saved.is_pregnant),
        pregnancy_expected_month: text(saved.pregnancy_expected_month),
        address_region_code: home.region,
        address_province_code: home.province,
        address_city_code: home.city,
        address_barangay_code: home.barangay,
        address_street: home.street,
        address_zip: home.zip,
        birth_region_code: text(saved.birth_region_code),
        birth_province_code: text(saved.birth_province_code),
        birth_city_code: text(saved.birth_city_code),
        birth_barangay_code: text(saved.birth_barangay_code),
        documents: noFiles(),
        remove_documents: [],
    };
}

const fileSize = (bytes: number) =>
    bytes >= 1024 * 1024
        ? `${(bytes / (1024 * 1024)).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;

function Field({
    id,
    label,
    error,
    className,
    children,
}: {
    id?: string;
    label: string;
    error?: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className={cn('min-w-0', className)}>
            <Label htmlFor={id} className="mb-1.5 block">
                {label}
            </Label>
            {children}
            <InputError message={error} className="mt-1" />
        </div>
    );
}

function Choice({
    label,
    value,
    options,
    onChange,
    error,
}: {
    label: string;
    value: string;
    options: { value: string; label: string }[];
    onChange: (value: string) => void;
    error?: string;
}) {
    const { t } = useTranslation();

    return (
        <Field label={label} error={error}>
            <Select value={value} onValueChange={onChange}>
                <SelectTrigger className="w-full" aria-label={label}>
                    <SelectValue placeholder={t('rbi.select')} />
                </SelectTrigger>
                <SelectContent>
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </Field>
    );
}

function RegistrationForm(props: Props) {
    const { t } = useTranslation();
    const { submission } = props;
    const { data, setData, post, processing, errors, transform } =
        useForm<FormFields>(initialFields(props));

    // Inertia names nested file errors with dots; show each under its own list.
    const fieldError = (key: string) =>
        (errors as Record<string, string | undefined>)[key];
    const documentError = (type: DocumentType) =>
        fieldError(`documents.${type}`) ??
        Object.entries(errors as Record<string, string>).find(([key]) =>
            key.startsWith(`documents.${type}.`),
        )?.[1];

    const option = (key: string) => ({ value: key, label: t(`option.${key}`) });

    const readAddress = (prefix: 'address' | 'birth'): AddressValue => ({
        region: data[`${prefix}_region_code`],
        province: data[`${prefix}_province_code`],
        city: data[`${prefix}_city_code`],
        barangay: data[`${prefix}_barangay_code`],
        street: prefix === 'address' ? data.address_street : '',
        zip: prefix === 'address' ? data.address_zip : '',
    });

    const setAddress = (prefix: 'address' | 'birth') => (value: AddressValue) =>
        setData((current) => ({
            ...current,
            [`${prefix}_region_code`]: value.region,
            [`${prefix}_province_code`]: value.province,
            [`${prefix}_city_code`]: value.city,
            [`${prefix}_barangay_code`]: value.barangay,
            ...(prefix === 'address'
                ? { address_street: value.street, address_zip: value.zip }
                : {}),
        }));

    const addFiles = (type: DocumentType, list: FileList | null) => {
        if (!list) {
            return;
        }

        setData('documents', {
            ...data.documents,
            [type]: [...data.documents[type], ...Array.from(list)].slice(
                0,
                MAX_FILES[type],
            ),
        });
    };

    const dropFile = (type: DocumentType, index: number) =>
        setData('documents', {
            ...data.documents,
            [type]: data.documents[type].filter((_, i) => i !== index),
        });

    const toggleRemoval = (id: number) =>
        setData(
            'remove_documents',
            data.remove_documents.includes(id)
                ? data.remove_documents.filter((kept) => kept !== id)
                : [...data.remove_documents, id],
        );

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        // A claim that was unticked takes no proof with it.
        transform((fields) => ({
            ...fields,
            documents: Object.fromEntries(
                DOCUMENT_ORDER.map((type) => {
                    const claim = CLAIM_FOR_DOCUMENT[type];

                    return [
                        type,
                        claim && !fields[claim] ? [] : fields.documents[type],
                    ];
                }),
            ),
        }));
        post('/registration-form', {
            forceFormData: true,
            preserveScroll: true,
            // They are listed as already sent now; left here, the next save would send them twice.
            onSuccess: () =>
                setData((current) => ({
                    ...current,
                    documents: noFiles(),
                    remove_documents: [],
                })),
        });
    };

    const shownTypes = DOCUMENT_ORDER.filter((type) => {
        const claim = CLAIM_FOR_DOCUMENT[type];

        return !claim || data[claim];
    });

    return (
        <div className="flex min-h-screen flex-col bg-background bg-page-gradient text-foreground">
            <header className="mx-auto flex w-full max-w-3xl items-center justify-between gap-2 p-4">
                <div className="flex items-center gap-2">
                    <AppLogoIcon className="size-9" />
                    <span className="text-lg font-semibold tracking-tight">
                        resiTrack
                    </span>
                </div>
                <div className="flex items-center gap-1">
                    <LanguageSwitcher />
                    <Button asChild variant="ghost" size="sm">
                        <Link href={logout()} as="button">
                            <LogOut className="size-4" />
                            {t('rbi.logout')}
                        </Link>
                    </Button>
                </div>
            </header>

            <main className="mx-auto w-full max-w-3xl flex-1 space-y-4 px-4 pb-16">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">
                        {t('rbi.title')}
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        {t('rbi.subtitle')}
                    </p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {props.account.email}
                        {props.barangayName ? ` · ${props.barangayName}` : ''}
                    </p>
                </div>

                {submission?.status === 'pending' && (
                    <Card className="border-info/40 bg-info/5 py-0">
                        <CardContent className="flex gap-3 p-4 text-sm">
                            <Clock className="mt-0.5 size-5 shrink-0 text-info-text" />
                            <p>
                                {t('rbi.statusPending', {
                                    date: submission.submitted_at ?? '',
                                })}
                            </p>
                        </CardContent>
                    </Card>
                )}

                {submission?.status === 'returned' && (
                    <Card className="border-warning/50 bg-warning/5 py-0">
                        <CardContent className="flex gap-3 p-4 text-sm">
                            <CircleAlert className="mt-0.5 size-5 shrink-0 text-warning-text" />
                            <div className="space-y-1">
                                <p className="font-medium">
                                    {t('rbi.statusReturned')}
                                </p>
                                {submission.review_note && (
                                    <p className="whitespace-pre-line">
                                        <span className="font-medium">
                                            {t('rbi.noteLabel')}:
                                        </span>{' '}
                                        {submission.review_note}
                                    </p>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                )}

                <form onSubmit={submit} className="space-y-4">
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('rbi.sectionPersonal')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-2">
                            <Field
                                id="last_name"
                                label={t('rbi.lastName')}
                                error={errors.last_name}
                            >
                                <Input
                                    id="last_name"
                                    value={data.last_name}
                                    onChange={(e) =>
                                        setData('last_name', e.target.value)
                                    }
                                    required
                                />
                            </Field>
                            <Field
                                id="first_name"
                                label={t('rbi.firstName')}
                                error={errors.first_name}
                            >
                                <Input
                                    id="first_name"
                                    value={data.first_name}
                                    onChange={(e) =>
                                        setData('first_name', e.target.value)
                                    }
                                    required
                                />
                            </Field>
                            <Field
                                id="middle_name"
                                label={t('rbi.middleName')}
                                error={errors.middle_name}
                            >
                                <Input
                                    id="middle_name"
                                    value={data.middle_name}
                                    onChange={(e) =>
                                        setData('middle_name', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                id="suffix"
                                label={t('rbi.suffix')}
                                error={errors.suffix}
                            >
                                <Input
                                    id="suffix"
                                    value={data.suffix}
                                    onChange={(e) =>
                                        setData('suffix', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                id="date_of_birth"
                                label={t('rbi.dateOfBirth')}
                                error={errors.date_of_birth}
                            >
                                <Input
                                    id="date_of_birth"
                                    type="date"
                                    value={data.date_of_birth}
                                    onChange={(e) =>
                                        setData('date_of_birth', e.target.value)
                                    }
                                    required
                                />
                            </Field>
                            <Choice
                                label={t('rbi.sex')}
                                value={data.sex}
                                options={[
                                    { value: 'male', label: t('rbi.male') },
                                    { value: 'female', label: t('rbi.female') },
                                ]}
                                onChange={(value) => setData('sex', value)}
                                error={errors.sex}
                            />
                            <Choice
                                label={t('field.civil_status')}
                                value={data.civil_status}
                                options={[
                                    'single',
                                    'married',
                                    'widowed',
                                    'separated',
                                ].map(option)}
                                onChange={(value) =>
                                    setData('civil_status', value)
                                }
                                error={errors.civil_status}
                            />
                            <Field
                                id="religion"
                                label={t('rbi.religion')}
                                error={errors.religion}
                            >
                                <Input
                                    id="religion"
                                    value={data.religion}
                                    onChange={(e) =>
                                        setData('religion', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                id="citizenship"
                                label={t('rbi.citizenship')}
                                error={errors.citizenship}
                            >
                                <Input
                                    id="citizenship"
                                    value={data.citizenship}
                                    onChange={(e) =>
                                        setData('citizenship', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                id="philsys_card_no"
                                label={t('rbi.philsys')}
                                error={errors.philsys_card_no}
                            >
                                <Input
                                    id="philsys_card_no"
                                    inputMode="numeric"
                                    value={data.philsys_card_no}
                                    onChange={(e) =>
                                        setData(
                                            'philsys_card_no',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <div className="sm:col-span-2">
                                <Label className="mb-1.5 block">
                                    {t('rbi.placeOfBirth')}
                                </Label>
                                <AddressPicker
                                    idPrefix="birth"
                                    narrow
                                    value={readAddress('birth')}
                                    onChange={setAddress('birth')}
                                    showBarangay={false}
                                    showStreetAndZip={false}
                                    error={errors.birth_city_code}
                                />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('rbi.sectionAddress')}</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                {t('rbi.addressHint')}
                            </p>
                            <AddressPicker
                                idPrefix="address"
                                narrow
                                value={readAddress('address')}
                                onChange={setAddress('address')}
                                error={
                                    errors.address_barangay_code ||
                                    errors.address_city_code ||
                                    errors.address_street ||
                                    errors.address_zip
                                }
                            />
                            <Field
                                id="residency_start_date"
                                label={t('rbi.residencySince')}
                                error={errors.residency_start_date}
                                className="max-w-xs"
                            >
                                <Input
                                    id="residency_start_date"
                                    type="date"
                                    value={data.residency_start_date}
                                    onChange={(e) =>
                                        setData(
                                            'residency_start_date',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('rbi.sectionWork')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-2">
                            <Field
                                id="contact_number"
                                label={t('field.contact_number')}
                                error={errors.contact_number}
                            >
                                <Input
                                    id="contact_number"
                                    inputMode="tel"
                                    placeholder="09XXXXXXXXX"
                                    value={data.contact_number}
                                    onChange={(e) =>
                                        setData(
                                            'contact_number',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                id="occupation"
                                label={t('field.occupation')}
                                error={errors.occupation}
                            >
                                <Input
                                    id="occupation"
                                    value={data.occupation}
                                    onChange={(e) =>
                                        setData('occupation', e.target.value)
                                    }
                                />
                            </Field>
                            <Choice
                                label={t('field.employment_status')}
                                value={data.employment_status}
                                options={[
                                    'employed',
                                    'unemployed',
                                    'self_employed',
                                ].map(option)}
                                onChange={(value) =>
                                    setData('employment_status', value)
                                }
                                error={errors.employment_status}
                            />
                            <Field
                                id="monthly_income"
                                label={t('field.monthly_income')}
                                error={errors.monthly_income}
                            >
                                <Input
                                    id="monthly_income"
                                    type="number"
                                    min="0"
                                    value={data.monthly_income}
                                    onChange={(e) =>
                                        setData(
                                            'monthly_income',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Choice
                                label={t('field.education_level')}
                                value={data.education_level}
                                options={[
                                    'elementary',
                                    'highschool',
                                    'college',
                                    'vocational',
                                    'none',
                                ].map(option)}
                                onChange={(value) =>
                                    setData('education_level', value)
                                }
                                error={errors.education_level}
                            />
                            <Choice
                                label={t('field.education_status')}
                                value={data.education_status}
                                options={[
                                    'enrolled',
                                    'not_enrolled',
                                    'graduated',
                                ].map(option)}
                                onChange={(value) =>
                                    setData('education_status', value)
                                }
                                error={errors.education_status}
                            />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('rbi.sectionSectors')}</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <p className="text-sm text-muted-foreground">
                                {t('rbi.sectorsHint')}
                            </p>
                            {(
                                [
                                    ['is_pwd', 'rbi.isPwd'],
                                    ['is_solo_parent', 'rbi.isSoloParent'],
                                    ...(data.sex === 'female'
                                        ? [['is_pregnant', 'rbi.isPregnant']]
                                        : []),
                                ] as [
                                    'is_pwd' | 'is_solo_parent' | 'is_pregnant',
                                    string,
                                ][]
                            ).map(([key, label]) => (
                                <div
                                    key={key}
                                    className="flex items-center gap-3"
                                >
                                    <Checkbox
                                        id={key}
                                        checked={data[key]}
                                        onCheckedChange={(checked) =>
                                            setData(key, checked === true)
                                        }
                                    />
                                    <Label htmlFor={key}>{t(label)}</Label>
                                </div>
                            ))}
                            <InputError message={errors.is_pregnant} />
                            {data.is_pregnant && data.sex === 'female' && (
                                <Field
                                    id="pregnancy_expected_month"
                                    label={t('profile.expectedMonth')}
                                    error={errors.pregnancy_expected_month}
                                    className="max-w-xs"
                                >
                                    <Input
                                        id="pregnancy_expected_month"
                                        type="month"
                                        value={data.pregnancy_expected_month}
                                        onChange={(e) =>
                                            setData(
                                                'pregnancy_expected_month',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('rbi.sectionDocuments')}</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <p className="text-sm text-muted-foreground">
                                {t('rbi.docsHint')}
                            </p>
                            {shownTypes.map((type) => {
                                const sent = (
                                    submission?.documents ?? []
                                ).filter((document) => document.type === type);
                                const added = data.documents[type];
                                const kept = sent.filter(
                                    (document) =>
                                        !data.remove_documents.includes(
                                            document.id,
                                        ),
                                ).length;
                                const full =
                                    kept + added.length >= MAX_FILES[type];

                                return (
                                    <div key={type} className="space-y-2">
                                        <div>
                                            <p className="text-sm font-medium">
                                                {t(`rbi.doc.${type}`)}
                                            </p>
                                            {type === 'valid_id' && (
                                                <p className="text-xs text-muted-foreground">
                                                    {t('rbi.doc.valid_idHint')}
                                                </p>
                                            )}
                                        </div>

                                        {sent.map((document) => {
                                            const removing =
                                                data.remove_documents.includes(
                                                    document.id,
                                                );

                                            return (
                                                <div
                                                    key={document.id}
                                                    className={cn(
                                                        'flex items-center gap-2 rounded-md border px-3 py-2 text-sm',
                                                        removing &&
                                                            'opacity-60',
                                                    )}
                                                >
                                                    <FileText className="size-4 shrink-0 text-muted-foreground" />
                                                    <a
                                                        href={document.url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className={cn(
                                                            'min-w-0 flex-1 truncate hover:underline',
                                                            removing &&
                                                                'line-through',
                                                        )}
                                                    >
                                                        {document.original_name}
                                                    </a>
                                                    <span className="shrink-0 text-xs text-muted-foreground">
                                                        {removing
                                                            ? t(
                                                                  'rbi.willRemove',
                                                              )
                                                            : t('rbi.sent')}
                                                    </span>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() =>
                                                            toggleRemoval(
                                                                document.id,
                                                            )
                                                        }
                                                    >
                                                        {removing ? (
                                                            <>
                                                                <Undo2 className="size-4" />
                                                                {t('rbi.undo')}
                                                            </>
                                                        ) : (
                                                            <>
                                                                <X className="size-4" />
                                                                {t(
                                                                    'rbi.remove',
                                                                )}
                                                            </>
                                                        )}
                                                    </Button>
                                                </div>
                                            );
                                        })}

                                        {added.map((file, index) => (
                                            <div
                                                key={`${file.name}-${index}`}
                                                className="flex items-center gap-2 rounded-md border border-primary/40 bg-primary/5 px-3 py-2 text-sm"
                                            >
                                                <Paperclip className="size-4 shrink-0 text-primary" />
                                                <span className="min-w-0 flex-1 truncate">
                                                    {file.name}
                                                </span>
                                                <span className="shrink-0 text-xs text-muted-foreground">
                                                    {fileSize(file.size)}
                                                </span>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        dropFile(type, index)
                                                    }
                                                    aria-label={`${t('rbi.remove')} ${file.name}`}
                                                >
                                                    <X className="size-4" />
                                                </Button>
                                            </div>
                                        ))}

                                        {!full && (
                                            <label className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-dashed px-3 py-2 text-sm font-medium hover:bg-accent">
                                                <Paperclip className="size-4" />
                                                {t('rbi.addFiles')}
                                                <input
                                                    type="file"
                                                    multiple
                                                    accept="image/jpeg,image/png,image/webp,application/pdf"
                                                    className="sr-only"
                                                    onChange={(event) => {
                                                        addFiles(
                                                            type,
                                                            event.target.files,
                                                        );
                                                        event.target.value = '';
                                                    }}
                                                />
                                            </label>
                                        )}
                                        <InputError
                                            message={documentError(type)}
                                        />
                                    </div>
                                );
                            })}
                        </CardContent>
                    </Card>

                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-sm text-muted-foreground">
                            {t('rbi.inPerson')}
                        </p>
                        <Button
                            type="submit"
                            size="lg"
                            disabled={processing}
                            className="shrink-0"
                        >
                            {submission?.status === 'returned'
                                ? t('rbi.resubmit')
                                : submission?.status === 'pending'
                                  ? t('rbi.update')
                                  : t('rbi.submit')}
                        </Button>
                    </div>
                </form>
            </main>
        </div>
    );
}

export default function RegistrationFormPage(props: Props) {
    return (
        <LanguageProvider>
            <Head title="Registration form" />
            <RegistrationForm {...props} />
        </LanguageProvider>
    );
}
