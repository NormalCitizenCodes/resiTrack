import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Bell,
    CircleAlert,
    Clock,
    FileText,
    LogOut,
    Paperclip,
    Undo2,
    X,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEventHandler } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { confirmDialog } from '@/components/confirm-dialog';
import { DraftNotice } from '@/components/draft-notice';
import { FormProgress } from '@/components/form-progress';
import type { FormSection } from '@/components/form-progress';
import InputError from '@/components/input-error';
import { LanguageSwitcher } from '@/components/language-switcher';
import {
    AddressText,
    DocumentList,
    formatDay,
    ReviewScreen,
    SentScreen,
} from '@/components/registration-review';
import type { ReviewSection } from '@/components/registration-review';
import { RequiredMark } from '@/components/required-mark';
import {
    AddressSection,
    CheckboxField,
    ChoiceField,
    ContactSection,
    Field,
    flattenAddress,
    FormCard,
    PersonalSection,
    readAddress,
    SectorsSection,
    SelectField,
    TextField,
    toAddress,
} from '@/components/resident-fields';
import type {
    AddressDefaults,
    FieldsProps,
    Prefix,
    ResidentFieldValues,
} from '@/components/resident-fields';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useComfortableScale } from '@/hooks/use-comfortable-scale';
import { useFormDraft } from '@/hooks/use-form-draft';
import { LanguageProvider, useTranslation } from '@/hooks/use-translation';
import { incomeLabel } from '@/lib/income';
import { shrinkPhoto } from '@/lib/shrink-photo';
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
    status: 'pending' | 'returned' | 'approved' | 'rejected';
    data: Record<string, string | boolean | number | null>;
    review_note: string | null;
    submitted_at: string | null;
    documents: SentDocument[];
};

type Zone = { id: number; zone_name: string };

type Props = {
    account: { name: string; email: string | null };
    barangayName: string | null;
    submission: Submission | null;
    addressDefaults: AddressDefaults | null;
    zones: Zone[];
};

type HouseholdStatus = 'registered' | 'new' | 'unsure';

const HOUSEHOLD_CHOICES: HouseholdStatus[] = ['registered', 'new', 'unsure'];

const RELATIONSHIPS = [
    'spouse',
    'child',
    'parent',
    'sibling',
    'grandchild',
    'relative',
    'boarder',
    'other',
];

const DOCUMENT_ORDER: DocumentType[] = [
    'valid_id',
    'pwd_id',
    'solo_parent_id',
    'prenatal_record',
    'other',
];

// A claim needs its proof; the other two kinds are always shown.
const CLAIM_FOR_DOCUMENT: Partial<
    Record<DocumentType, 'is_pwd' | 'is_solo_parent' | 'is_pregnant'>
> = {
    pwd_id: 'is_pwd',
    solo_parent_id: 'is_solo_parent',
    prenatal_record: 'is_pregnant',
};

const ACCEPTED = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

const MAX_FILE_BYTES = 5 * 1024 * 1024;

const MAX_FILES: Record<DocumentType, number> = {
    valid_id: 2,
    pwd_id: 2,
    solo_parent_id: 2,
    prenatal_record: 2,
    other: 3,
};

type FormFields = ResidentFieldValues &
    Record<`${'address' | 'previous'}_${'street' | 'zip'}`, string> &
    Record<
        `${Prefix}_${'region' | 'province' | 'city' | 'barangay'}_code`,
        string
    > & {
        household_status: HouseholdStatus | '';
        household_number: string;
        household_head_name: string;
        household_relationship: string;
        household_zone_id: string;
        household_member_count: string;
        is_household_head: boolean;
        mother_name: string;
        father_name: string;
        guardian_name: string;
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
    const value = (key: string) => text(saved[key]);
    const [first, ...rest] = props.account.name.trim().split(/\s+/);

    // A first visit starts on the resident's own barangay; a saved form shows what was saved.
    const home = value('address_city_code')
        ? readAddress(saved, 'address')
        : toAddress(props.addressDefaults);

    return {
        ...(flattenAddress('address', home) as FormFields),
        ...flattenAddress('birth', readAddress(saved, 'birth')),
        ...flattenAddress('previous', readAddress(saved, 'previous')),
        philsys_card_no: value('philsys_card_no'),
        last_name: value('last_name') || rest.join(' '),
        first_name: value('first_name') || (first ?? ''),
        middle_name: value('middle_name'),
        suffix: value('suffix'),
        date_of_birth: value('date_of_birth').substring(0, 10),
        place_of_birth: value('place_of_birth'),
        sex: value('sex'),
        civil_status: value('civil_status'),
        religion: value('religion'),
        citizenship: value('citizenship') || 'Filipino',
        contact_number: value('contact_number'),
        address: value('address'),
        previous_address: value('previous_address'),
        residency_start_date: value('residency_start_date').substring(0, 10),
        occupation: value('occupation'),
        employment_status: value('employment_status'),
        education_level: value('education_level'),
        education_status: value('education_status'),
        monthly_income: value('monthly_income'),
        is_pwd: Boolean(saved.is_pwd),
        is_solo_parent: Boolean(saved.is_solo_parent),
        is_pregnant: Boolean(saved.is_pregnant),
        pregnancy_expected_month: value('pregnancy_expected_month'),
        household_status: value('household_status') as HouseholdStatus | '',
        household_number: value('household_number'),
        household_head_name: value('household_head_name'),
        household_relationship: value('household_relationship'),
        household_zone_id: value('household_zone_id'),
        household_member_count: value('household_member_count'),
        is_household_head: Boolean(saved.is_household_head),
        mother_name: value('mother_name'),
        father_name: value('father_name'),
        guardian_name: value('guardian_name'),
        documents: noFiles(),
        remove_documents: [],
    };
}

const fileSize = (bytes: number) =>
    bytes >= 1024 * 1024
        ? `${(bytes / (1024 * 1024)).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;

/**
 * The household as the resident describes it. There is no search and no answer about whether a
 * number exists: only barangay staff look through the records, when they review the form.
 */
function HouseholdSection({
    zones,
    ...fields
}: FieldsProps & { zones: Zone[] }) {
    const { data, update, errors, t } = fields;
    const status = text(data.household_status);
    const isHead = Boolean(data.is_household_head);
    const known = status === 'registered' || status === 'unsure';

    return (
        <FormCard
            id="section-household"
            title={t('rbi.sectionHousehold')}
            className="space-y-4"
        >
            <fieldset>
                <legend className="mb-2 text-sm font-medium">
                    {t('rbi.householdQuestion')} <RequiredMark t={t} />
                </legend>
                <div className="grid gap-2 md:grid-cols-3">
                    {HOUSEHOLD_CHOICES.map((choice) => (
                        <label
                            key={choice}
                            className={cn(
                                'flex cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2.5 text-sm transition-colors focus-within:ring-[3px] focus-within:ring-ring/50',
                                status === choice
                                    ? 'border-primary bg-primary/5 font-medium'
                                    : 'hover:bg-accent',
                            )}
                        >
                            <input
                                type="radio"
                                name="household_status"
                                value={choice}
                                checked={status === choice}
                                onChange={() =>
                                    update({ household_status: choice })
                                }
                                className="size-4 accent-primary outline-none"
                            />
                            {t(`rbi.household.${choice}`)}
                        </label>
                    ))}
                </div>
                <InputError
                    message={errors.household_status}
                    className="mt-1"
                />
            </fieldset>

            {status === 'unsure' && (
                <p className="rounded-md bg-info/5 px-3 py-2 text-sm text-info-text">
                    {t('rbi.householdUnsureHint')}
                </p>
            )}

            {known && (
                <TextField
                    {...fields}
                    name="household_number"
                    label={t('rbi.householdNumber')}
                    placeholder="HH-000012"
                    maxLength={50}
                    hint={t('rbi.householdNumberHint')}
                    className="max-w-xl"
                />
            )}

            {status === 'new' && (
                <div className="grid gap-4 md:grid-cols-3">
                    {zones.length > 0 && (
                        <Field
                            id="household_zone_id"
                            label={t('rbi.householdZone')}
                            error={errors.household_zone_id}
                        >
                            <SelectField
                                id="household_zone_id"
                                value={text(data.household_zone_id)}
                                onChange={(value) =>
                                    update({ household_zone_id: value })
                                }
                                options={zones.map((zone) => ({
                                    value: String(zone.id),
                                    label: zone.zone_name,
                                }))}
                                placeholder={t('rbi.select')}
                            />
                        </Field>
                    )}
                    <TextField
                        {...fields}
                        name="household_member_count"
                        label={t('rbi.householdMembers')}
                        type="number"
                        min="1"
                        max="50"
                        inputMode="numeric"
                    />
                </div>
            )}

            {status !== '' && (
                <div>
                    <CheckboxField
                        id="is_household_head"
                        label={t('rbi.isHouseholdHead')}
                        checked={isHead}
                        onChange={(value) =>
                            update({ is_household_head: value })
                        }
                    />
                    <InputError
                        message={errors.is_household_head}
                        className="mt-1"
                    />
                </div>
            )}

            {status !== '' && !isHead && (
                <div className="grid gap-4 md:grid-cols-3">
                    <TextField
                        {...fields}
                        name="household_head_name"
                        label={t('rbi.householdHead')}
                        maxLength={150}
                        hint={
                            status === 'registered'
                                ? t('rbi.householdHeadHint')
                                : undefined
                        }
                    />
                    <ChoiceField
                        {...fields}
                        name="household_relationship"
                        label={t('rbi.householdRelationship')}
                        options={RELATIONSHIPS}
                    />
                </div>
            )}
        </FormCard>
    );
}

function RegistrationForm(props: Props) {
    const { t } = useTranslation();
    useComfortableScale();
    const page = usePage().props;
    const unread = page.unreadNotifications;
    const { submission } = props;
    const { data, setData, post, processing, errors, transform, isDirty } =
        useForm<FormFields>(initialFields(props));
    // A reload, a closed tab or a phone that drops the page while the camera is open keeps the
    // answers on this device; the photos must be added again (see hooks/use-form-draft).
    const draft = useFormDraft({
        form: 'registration',
        owner: page.auth.user?.id,
        data,
        setData,
        omit: ['documents', 'remove_documents'],
        enabled: submission?.status !== 'rejected',
    });

    // The form, then "Check your answers", then "Your form was sent". A form already waiting for
    // review opens on the sent screen. The form stays mounted (hidden), so nothing typed is lost.
    const [step, setStep] = useState<'form' | 'review' | 'sent'>(
        submission?.status === 'pending' ? 'sent' : 'form',
    );

    const go = (next: typeof step, target?: string) => {
        setStep(next);
        // After the switch has rendered: land on the part asked for, or the new screen's heading.
        setTimeout(() => {
            const element = target
                ? document.querySelector<HTMLElement>(target)
                : document.getElementById(`${next}-title`);

            if (!element) {
                window.scrollTo({ top: 0 });

                return;
            }

            element.scrollIntoView({ block: 'start' });
            element.focus({ preventScroll: true });
        }, 0);
    };

    const fields: FieldsProps = {
        data,
        update: (changed) => setData((current) => ({ ...current, ...changed })),
        errors: errors as FieldsProps['errors'],
        t,
    };

    // Inertia names nested file errors with dots; show each under its own list.
    const documentError = (type: DocumentType) =>
        fields.errors[`documents.${type}`] ??
        Object.entries(fields.errors).find(([key]) =>
            key.startsWith(`documents.${type}.`),
        )?.[1];

    const [preparing, setPreparing] = useState(false);
    const [fileProblem, setFileProblem] = useState<
        Partial<Record<DocumentType, string>>
    >({});

    const addFiles = async (type: DocumentType, list: File[]) => {
        if (list.length === 0) {
            return;
        }

        setPreparing(true);
        const files = await Promise.all(list.map(shrinkPhoto));
        setPreparing(false);

        const usable = files.filter(
            (file) =>
                ACCEPTED.includes(file.type) && file.size <= MAX_FILE_BYTES,
        );
        const kept = (props.submission?.documents ?? []).filter(
            (document) =>
                document.type === type &&
                !data.remove_documents.includes(document.id),
        ).length;

        setFileProblem((current) => ({
            ...current,
            [type]:
                usable.length < files.length ? t('rbi.fileProblem') : undefined,
        }));
        setData((current) => ({
            ...current,
            documents: {
                ...current.documents,
                [type]: [...current.documents[type], ...usable].slice(
                    0,
                    Math.max(0, MAX_FILES[type] - kept),
                ),
            },
        }));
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

    // Sending the form only opens the check; the browser has already checked required boxes.
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        go('review');
    };

    const send = () => {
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
            onSuccess: () => {
                setData((current) => ({
                    ...current,
                    documents: noFiles(),
                    remove_documents: [],
                }));
                draft.sent();
                go('sent');
            },
            // Back to the form; app.tsx then moves to the first answer that was not accepted.
            onError: () => setStep('form'),
        });
    };

    const shownTypes = DOCUMENT_ORDER.filter((type) => {
        const claim = CLAIM_FOR_DOCUMENT[type];

        return !claim || data[claim];
    });

    // Progress only reports what the server will require; it never blocks sending.
    const has = (type: DocumentType) =>
        data.documents[type].length > 0 ||
        (submission?.documents ?? []).some(
            (document) =>
                document.type === type &&
                !data.remove_documents.includes(document.id),
        );
    const personal = [
        data.last_name,
        data.first_name,
        data.date_of_birth,
        data.sex,
        data.civil_status,
    ].map((value) => value.trim() !== '');
    const address = [data.address_barangay_code !== ''];
    const household = [
        data.household_status !== '',
        ...(data.household_status === 'registered'
            ? [
                  data.is_household_head ||
                      data.household_number.trim() !== '' ||
                      data.household_head_name.trim() !== '',
              ]
            : []),
    ];
    const pregnancy = data.is_pregnant
        ? [data.pregnancy_expected_month !== '']
        : [];
    const documents = shownTypes.filter((type) => type !== 'other').map(has);
    const required = [
        ...personal,
        ...address,
        ...household,
        ...pregnancy,
        ...documents,
    ];
    const state = (checks: boolean[]) =>
        checks.every(Boolean) ? ('done' as const) : ('todo' as const);
    const any = (...values: (string | boolean)[]) =>
        values.some(Boolean) ? ('done' as const) : ('open' as const);
    const sections: FormSection[] = [
        {
            id: 'section-personal',
            label: t('rbi.chip.personal'),
            state: state(personal),
        },
        {
            id: 'section-address',
            label: t('rbi.chip.address'),
            state: state(address),
        },
        {
            id: 'section-contact',
            label: t('rbi.chip.contact'),
            state: any(
                data.contact_number,
                data.occupation,
                data.employment_status,
                data.monthly_income,
                data.education_level,
                data.education_status,
            ),
        },
        {
            id: 'section-household',
            label: t('rbi.chip.household'),
            state: state(household),
        },
        {
            id: 'section-family',
            label: t('rbi.chip.family'),
            state: any(data.mother_name, data.father_name, data.guardian_name),
        },
        {
            id: 'section-sectors',
            label: t('rbi.chip.sectors'),
            state:
                pregnancy.length > 0 && !pregnancy[0]
                    ? 'todo'
                    : any(data.is_pwd, data.is_solo_parent, data.is_pregnant),
        },
        {
            id: 'section-documents',
            label: t('rbi.chip.documents'),
            state: state(documents),
        },
    ];

    // What "Check your answers" lists: the answers as the barangay will read them.
    const option = (value: string) => (value ? t(`rbi.option.${value}`) : '');
    const yesNo = (value: boolean) =>
        value ? t('review.yes') : t('review.no');
    const householdStatus = data.household_status;
    const sectorNames = [
        data.is_pwd && t('rbi.isPwd'),
        data.is_solo_parent && t('rbi.isSoloParent'),
        data.is_pregnant && t('rbi.isPregnant'),
    ].filter(Boolean);
    const review: ReviewSection[] = [
        {
            id: 'section-personal',
            title: t('rbi.sectionPersonal'),
            rows: [
                {
                    label: t('review.name'),
                    value: [
                        data.first_name,
                        data.middle_name,
                        data.last_name,
                        data.suffix,
                    ]
                        .map((part) => part.trim())
                        .filter(Boolean)
                        .join(' '),
                },
                { label: t('rbi.philsys'), value: data.philsys_card_no },
                {
                    label: t('rbi.dateOfBirth'),
                    value: formatDay(data.date_of_birth, t),
                },
                {
                    label: t('rbi.placeOfBirth'),
                    value:
                        data.birth_region_code || data.place_of_birth ? (
                            <AddressText
                                value={readAddress(data, 'birth')}
                                fallback={data.place_of_birth}
                            />
                        ) : null,
                },
                { label: t('rbi.sex'), value: option(data.sex) },
                {
                    label: t('rbi.civilStatus'),
                    value: option(data.civil_status),
                },
                { label: t('rbi.religion'), value: data.religion },
                { label: t('rbi.citizenship'), value: data.citizenship },
            ],
        },
        {
            id: 'section-address',
            title: t('rbi.sectionAddress'),
            rows: [
                {
                    label: t('review.home'),
                    value:
                        data.address_region_code || data.address ? (
                            <AddressText
                                value={readAddress(data, 'address')}
                                fallback={data.address}
                            />
                        ) : null,
                },
                {
                    label: t('rbi.residencySince'),
                    value: formatDay(data.residency_start_date, t),
                },
                ...(data.previous_region_code || data.previous_address
                    ? [
                          {
                              label: t('review.previous'),
                              value: (
                                  <AddressText
                                      value={readAddress(data, 'previous')}
                                      fallback={data.previous_address}
                                  />
                              ),
                          },
                      ]
                    : []),
            ],
        },
        {
            id: 'section-contact',
            title: t('rbi.sectionContact'),
            rows: [
                { label: t('rbi.contactNumber'), value: data.contact_number },
                { label: t('rbi.email'), value: props.account.email },
                {
                    label: t('rbi.employmentStatus'),
                    value: option(data.employment_status),
                },
                ...(data.employment_status === 'unemployed'
                    ? []
                    : [{ label: t('rbi.occupation'), value: data.occupation }]),
                {
                    label: t('rbi.monthlyIncome'),
                    value: incomeLabel(data.monthly_income, t),
                },
                {
                    label: t('rbi.educationLevel'),
                    value: option(data.education_level),
                },
                {
                    label: t('rbi.educationStatus'),
                    value: option(data.education_status),
                },
            ],
        },
        {
            id: 'section-household',
            title: t('rbi.sectionHousehold'),
            rows: [
                {
                    label: t('rbi.householdQuestion'),
                    value: householdStatus
                        ? t(`rbi.household.${householdStatus}`)
                        : '',
                },
                ...(householdStatus === 'registered' ||
                householdStatus === 'unsure'
                    ? [
                          {
                              label: t('rbi.householdNumber'),
                              value: data.household_number,
                          },
                      ]
                    : []),
                ...(householdStatus === 'new'
                    ? [
                          ...(props.zones.length > 0
                              ? [
                                    {
                                        label: t('rbi.householdZone'),
                                        value:
                                            props.zones.find(
                                                (zone) =>
                                                    String(zone.id) ===
                                                    data.household_zone_id,
                                            )?.zone_name ?? '',
                                    },
                                ]
                              : []),
                          {
                              label: t('rbi.householdMembers'),
                              value: data.household_member_count,
                          },
                      ]
                    : []),
                ...(householdStatus
                    ? [
                          {
                              label: t('rbi.isHouseholdHead'),
                              value: yesNo(data.is_household_head),
                          },
                      ]
                    : []),
                ...(householdStatus && !data.is_household_head
                    ? [
                          {
                              label: t('rbi.householdHead'),
                              value: data.household_head_name,
                          },
                          {
                              label: t('rbi.householdRelationship'),
                              value: option(data.household_relationship),
                          },
                      ]
                    : []),
            ],
        },
        {
            id: 'section-family',
            title: t('rbi.sectionFamily'),
            rows: (['mother', 'father', 'guardian'] as const).map((who) => ({
                label: t(`rbi.${who}`),
                value: data[`${who}_name`],
            })),
        },
        {
            id: 'section-sectors',
            title: t('rbi.sectionSectors'),
            rows: [
                {
                    label: t('review.sectors'),
                    value:
                        sectorNames.length > 0
                            ? sectorNames.join(', ')
                            : t('review.noSector'),
                },
                ...(data.is_pregnant
                    ? [
                          {
                              label: t('rbi.expectedMonth'),
                              value: formatDay(
                                  data.pregnancy_expected_month,
                                  t,
                              ),
                          },
                      ]
                    : []),
            ],
        },
        {
            id: 'section-documents',
            title: t('rbi.sectionDocuments'),
            rows: shownTypes.map((type) => {
                const kept = (submission?.documents ?? [])
                    .filter(
                        (document) =>
                            document.type === type &&
                            !data.remove_documents.includes(document.id),
                    )
                    .map((document) => document.original_name);
                const sending = data.documents[type];

                return {
                    label: t(`rbi.doc.${type}`),
                    value:
                        kept.length + sending.length > 0 ? (
                            <DocumentList sending={sending} kept={kept} t={t} />
                        ) : null,
                };
            }),
        },
    ];
    const sendLabel =
        submission?.status === 'returned'
            ? t('rbi.resubmit')
            : submission?.status === 'pending'
              ? t('rbi.update')
              : t('rbi.submit');

    return (
        <div className="flex min-h-screen flex-col bg-background bg-page-gradient text-foreground">
            <header className="mx-auto flex w-full max-w-5xl items-center justify-between gap-2 p-4">
                <div className="flex items-center gap-2">
                    <AppLogoIcon className="size-9" />
                    <span className="text-lg font-semibold tracking-tight max-sm:sr-only">
                        resiTrack
                    </span>
                </div>
                <div className="flex items-center gap-1">
                    <Button
                        asChild
                        variant="ghost"
                        size="icon"
                        className="relative"
                    >
                        <Link
                            href="/notifications"
                            aria-label={
                                unread > 0
                                    ? `${t('notifications.title')}: ${t('notifications.unread', { count: unread })}`
                                    : t('notifications.title')
                            }
                            onClick={(event) => {
                                // What is typed here lives only on this page until it is sent.
                                if (!isDirty) {
                                    return;
                                }

                                event.preventDefault();
                                void confirmDialog({
                                    title: t('rbi.leaveTitle'),
                                    description: t('rbi.leaveText'),
                                    confirmLabel: t('rbi.leaveConfirm'),
                                }).then(
                                    (ok) =>
                                        ok && router.visit('/notifications'),
                                );
                            }}
                        >
                            <Bell className="size-4" />
                            {unread > 0 && (
                                <span
                                    aria-hidden="true"
                                    className="absolute top-1 right-1 size-2 rounded-full bg-destructive"
                                />
                            )}
                        </Link>
                    </Button>
                    <LanguageSwitcher />
                    <Button asChild variant="ghost" size="sm">
                        <Link href={logout()} as="button">
                            <LogOut className="size-4" />
                            {t('rbi.logout')}
                        </Link>
                    </Button>
                </div>
            </header>

            <main className="mx-auto w-full max-w-5xl flex-1 space-y-4 px-4 pb-16">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">
                        {t('rbi.title')}
                    </h1>
                    {step !== 'sent' && (
                        <p className="text-sm text-muted-foreground">
                            {t('rbi.subtitle')}
                        </p>
                    )}
                    {props.barangayName && (
                        <p className="mt-1 text-sm font-medium">
                            {props.barangayName}
                        </p>
                    )}
                </div>

                {step === 'form' && submission?.status === 'pending' && (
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

                {step === 'form' && submission?.status === 'returned' && (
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

                {submission?.status === 'rejected' && (
                    <Card className="border-destructive/40 bg-destructive/5 py-0">
                        <CardContent className="flex gap-3 p-4 text-sm">
                            <CircleAlert className="mt-0.5 size-5 shrink-0 text-destructive" />
                            <div className="space-y-1">
                                <p className="font-medium">
                                    {t('rbi.statusRejected')}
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

                {step === 'review' && (
                    <ReviewScreen
                        sections={review}
                        missing={sections
                            .filter((section) => section.state === 'todo')
                            .map(({ id, label }) => ({ id, label }))}
                        onEdit={(id) => go('form', `#${id}`)}
                        onBack={() => go('form')}
                        onConfirm={send}
                        confirmLabel={sendLabel}
                        processing={processing || preparing}
                        t={t}
                    />
                )}

                {step === 'sent' && (
                    <SentScreen
                        barangayName={props.barangayName}
                        sentAt={submission?.submitted_at ?? null}
                        unsentChanges={draft.restoredAt !== null}
                        onView={() => go('form')}
                        t={t}
                    />
                )}

                {submission?.status !== 'rejected' && (
                    <form
                        onSubmit={submit}
                        hidden={step !== 'form'}
                        className="space-y-4"
                    >
                        <DraftNotice
                            restoredAt={draft.restoredAt}
                            onStartOver={draft.startOver}
                            onDismiss={draft.dismiss}
                            filesNote
                            t={t}
                        />
                        <FormProgress
                            done={required.filter(Boolean).length}
                            total={required.length}
                            sections={sections}
                            t={t}
                            readyKey="rbi.progressReadySend"
                        />

                        <PersonalSection {...fields} />

                        <AddressSection
                            {...fields}
                            hint={t('rbi.addressHint')}
                            movedLabel={t('rbi.movedHere')}
                            residencyHint={t('rbi.residencyHint')}
                        />

                        <ContactSection {...fields}>
                            <Field id="account_email" label={t('rbi.email')}>
                                <Input
                                    id="account_email"
                                    value={props.account.email ?? ''}
                                    readOnly
                                    disabled
                                />
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {t('rbi.emailHint')}
                                </p>
                            </Field>
                        </ContactSection>

                        <HouseholdSection {...fields} zones={props.zones} />

                        <FormCard
                            id="section-family"
                            title={t('rbi.sectionFamily')}
                            className="space-y-4"
                        >
                            <p className="text-sm text-muted-foreground">
                                {t('rbi.familyHint')}
                            </p>
                            <div className="grid gap-4 md:grid-cols-3">
                                {(
                                    ['mother', 'father', 'guardian'] as const
                                ).map((who) => (
                                    <TextField
                                        key={who}
                                        {...fields}
                                        name={`${who}_name`}
                                        label={t(`rbi.${who}`)}
                                        maxLength={150}
                                    />
                                ))}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {t('rbi.guardianHint')}
                            </p>
                        </FormCard>

                        <SectorsSection
                            {...fields}
                            hint={t('rbi.sectorsHint')}
                        />

                        <FormCard
                            id="section-documents"
                            title={t('rbi.sectionDocuments')}
                            className="space-y-5"
                        >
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
                                                        'flex flex-wrap items-center gap-2 rounded-md border px-3 py-2 text-sm',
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
                                                            'tap min-w-0 flex-1 basis-32 truncate hover:underline',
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
                                                {preparing
                                                    ? t('rbi.preparing')
                                                    : t('rbi.addFiles')}
                                                <input
                                                    type="file"
                                                    multiple
                                                    accept="image/jpeg,image/png,image/webp,application/pdf"
                                                    className="sr-only"
                                                    disabled={preparing}
                                                    onChange={(event) => {
                                                        void addFiles(
                                                            type,
                                                            Array.from(
                                                                event.target
                                                                    .files ??
                                                                    [],
                                                            ),
                                                        );
                                                        event.target.value = '';
                                                    }}
                                                />
                                            </label>
                                        )}
                                        <InputError
                                            message={
                                                fileProblem[type] ??
                                                documentError(type)
                                            }
                                        />
                                    </div>
                                );
                            })}
                        </FormCard>

                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <p className="text-sm text-muted-foreground">
                                {t('rbi.inPerson')}
                            </p>
                            <Button
                                type="submit"
                                size="lg"
                                disabled={processing || preparing}
                                className="h-12 shrink-0 text-base"
                            >
                                {t('review.next')}
                            </Button>
                        </div>
                    </form>
                )}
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
