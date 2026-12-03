import { Link, useForm, usePage } from '@inertiajs/react';
import type { FormEventHandler } from 'react';
import type { AddressValue } from '@/components/address-picker';
import { DraftNotice } from '@/components/draft-notice';
import { FormProgress } from '@/components/form-progress';
import type { FormSection } from '@/components/form-progress';
import { HouseholdPicker } from '@/components/household-picker';
import PasswordInput from '@/components/password-input';
import {
    AddressSection,
    ContactSection,
    Field,
    flattenAddress,
    PersonalSection,
    SectorsSection,
    toAddress,
} from '@/components/resident-fields';
import type {
    AddressDefaults,
    FieldsProps,
    Prefix,
    ResidentFieldValues,
} from '@/components/resident-fields';
import { ResidentPicker } from '@/components/resident-picker';
import type { PersonOption } from '@/components/resident-picker';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useFormDraft } from '@/hooks/use-form-draft';
import { english } from '@/lib/translations';
import type { Household, Resident } from '@/types';

type ResidentFormData = ResidentFieldValues & {
    household_id: string;
    is_household_leader: boolean;
    mother_resident_id: string;
    father_resident_id: string;
    guardian_resident_id: string;
    email: string;
    create_account: boolean;
    password: string;
    password_confirmation: string;
    linked_user_id: string;
    [key: string]: string | boolean;
};

const savedAddress = (
    resident: Resident | undefined,
    prefix: Prefix,
): AddressValue => ({
    region: resident?.[`${prefix}_region_code` as keyof Resident]
        ? String(resident[`${prefix}_region_code` as keyof Resident])
        : '',
    province: resident?.[`${prefix}_province_code` as keyof Resident]
        ? String(resident[`${prefix}_province_code` as keyof Resident])
        : '',
    city: resident?.[`${prefix}_city_code` as keyof Resident]
        ? String(resident[`${prefix}_city_code` as keyof Resident])
        : '',
    barangay: resident?.[`${prefix}_barangay_code` as keyof Resident]
        ? String(resident[`${prefix}_barangay_code` as keyof Resident])
        : '',
    street: resident?.[`${prefix}_street` as keyof Resident]
        ? String(resident[`${prefix}_street` as keyof Resident])
        : '',
    zip: resident?.[`${prefix}_zip` as keyof Resident]
        ? String(resident[`${prefix}_zip` as keyof Resident])
        : '',
});

function toInitial(
    resident?: Resident,
    addressDefaults?: AddressDefaults | null,
): ResidentFormData {
    // New records start on the staff member's own barangay; saved ones show what was saved.
    // "Add member" and account profiling pass a half-filled record with no id, which is still new.
    const home = resident?.address_city_code
        ? savedAddress(resident, 'address')
        : toAddress(resident?.id ? null : addressDefaults);

    return {
        ...flattenAddress('address', home),
        ...flattenAddress('birth', savedAddress(resident, 'birth')),
        ...flattenAddress('previous', savedAddress(resident, 'previous')),

        household_id: resident?.household_id
            ? String(resident.household_id)
            : '',
        mother_resident_id: resident?.mother_resident_id
            ? String(resident.mother_resident_id)
            : '',
        father_resident_id: resident?.father_resident_id
            ? String(resident.father_resident_id)
            : '',
        guardian_resident_id: resident?.guardian_resident_id
            ? String(resident.guardian_resident_id)
            : '',
        philsys_card_no: resident?.philsys_card_no ?? '',
        last_name: resident?.last_name ?? '',
        first_name: resident?.first_name ?? '',
        middle_name: resident?.middle_name ?? '',
        suffix: resident?.suffix ?? '',
        date_of_birth: resident?.date_of_birth
            ? resident.date_of_birth.substring(0, 10)
            : '',
        place_of_birth: resident?.place_of_birth ?? '',
        sex: resident?.sex ?? '',
        civil_status: resident?.civil_status ?? '',
        religion: resident?.religion ?? '',
        citizenship: resident?.citizenship ?? 'Filipino',
        contact_number: resident?.contact_number ?? '',
        email: resident?.email ?? '',
        address: resident?.address ?? '',
        residency_start_date: resident?.residency_start_date
            ? resident.residency_start_date.substring(0, 10)
            : '',
        previous_address: resident?.previous_address ?? '',
        occupation: resident?.occupation ?? '',
        employment_status: resident?.employment_status ?? '',
        education_level: resident?.education_level ?? '',
        education_status: resident?.education_status ?? '',
        monthly_income: resident?.monthly_income ?? '',
        is_pwd: resident?.is_pwd ?? false,
        is_solo_parent: resident?.is_solo_parent ?? false,
        is_pregnant: resident?.is_pregnant ?? false,
        pregnancy_expected_month:
            resident?.pregnancy_expected_month?.substring(0, 7) ?? '',
        is_household_leader:
            (
                resident as
                    (Resident & { is_household_leader?: boolean }) | undefined
            )?.is_household_leader ?? false,
        create_account: false,
        password: '',
        password_confirmation: '',
        linked_user_id: '',
    };
}

export type { AddressDefaults } from '@/components/resident-fields';

export function ResidentForm({
    mode,
    action,
    households,
    familyChoices = [],
    resident,
    submitLabel,
    linkedUserId,
    addressDefaults,
}: {
    mode: 'create' | 'edit';
    action: string;
    households: Household[];
    /** The people already linked as mother, father or guardian, so the pickers can name them. */
    familyChoices?: PersonOption[];
    resident?: Resident;
    submitLabel: string;
    linkedUserId?: number;
    addressDefaults?: AddressDefaults | null;
}) {
    const { data, setData, post, put, processing, errors } =
        useForm<ResidentFormData>({
            ...toInitial(resident, addressDefaults),
            linked_user_id: linkedUserId ? String(linkedUserId) : '',
        });

    // A new record only: an edit starts from what is saved, and a draft could hide a newer save.
    // Profiling for a particular account keeps its own draft, so one person's details never land
    // in another's. The household comes from the page (Add member), never from a draft.
    const draft = useFormDraft({
        form: linkedUserId
            ? `resident-create-for-${linkedUserId}`
            : 'resident-create',
        owner: usePage().props.auth.user?.id,
        data,
        setData,
        omit: [
            'password',
            'password_confirmation',
            'linked_user_id',
            'household_id',
        ],
        enabled: mode === 'create',
    });

    const fields: FieldsProps = {
        data,
        update: (changed) => setData((current) => ({ ...current, ...changed })),
        errors,
        t: english,
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        if (mode === 'create') {
            post(action, { onSuccess: draft.sent });
        } else {
            put(action);
        }
    };

    // Progress only reports what the server will require; it never blocks saving.
    const filled = (value: string | boolean) =>
        String(value).trim() !== '' && value !== false;
    const personal = [
        data.last_name,
        data.first_name,
        data.date_of_birth,
        data.sex,
        data.civil_status,
    ];
    const wantsAccount =
        mode === 'create' && !linkedUserId && data.create_account;
    const account = wantsAccount
        ? [data.email, data.password, data.password_confirmation]
        : [];
    const pregnancy = data.is_pregnant ? [data.pregnancy_expected_month] : [];
    const required = [...personal, ...account, ...pregnancy];
    const progress = {
        done: required.filter(filled).length,
        total: required.length,
    };

    const allIn = (values: (string | boolean)[]) => values.every(filled);
    const sections: FormSection[] = [
        {
            id: 'section-personal',
            label: 'Personal',
            state: allIn(personal) ? 'done' : 'todo',
        },
        ...(mode === 'create' && !linkedUserId
            ? [
                  {
                      id: 'section-account',
                      label: 'Portal account',
                      state: !wantsAccount
                          ? 'open'
                          : allIn(account)
                            ? 'done'
                            : 'todo',
                  } as FormSection,
              ]
            : []),
        {
            id: 'section-address',
            label: 'Address',
            state:
                filled(data.address_barangay_code) ||
                filled(data.address_city_code) ||
                filled(data.address)
                    ? 'done'
                    : 'open',
        },
        {
            id: 'section-contact',
            label: 'Contact',
            state: [
                data.contact_number,
                data.email,
                data.household_id,
                data.occupation,
                data.employment_status,
                data.monthly_income,
                data.education_level,
                data.education_status,
            ].some(filled)
                ? 'done'
                : 'open',
        },
        {
            id: 'section-family',
            label: 'Family',
            state: [
                data.mother_resident_id,
                data.father_resident_id,
                data.guardian_resident_id,
            ].some(filled)
                ? 'done'
                : 'open',
        },
        {
            id: 'section-sectors',
            label: 'Sectors',
            state:
                data.is_pregnant && !allIn(pregnancy)
                    ? 'todo'
                    : data.is_pwd || data.is_solo_parent || data.is_pregnant
                      ? 'done'
                      : 'open',
        },
    ];

    return (
        <form onSubmit={submit} className="space-y-4">
            <DraftNotice
                restoredAt={draft.restoredAt}
                onStartOver={draft.startOver}
                onDismiss={draft.dismiss}
                t={english}
            />
            <FormProgress
                done={progress.done}
                total={progress.total}
                sections={sections}
            />
            {linkedUserId ? (
                <Card className="border-primary/30 bg-primary/5">
                    <CardContent className="py-4 text-sm">
                        This profile will be linked to the existing resident
                        account. An official Resident ID will be assigned after
                        you submit. Do not create a second login.
                    </CardContent>
                </Card>
            ) : null}
            <PersonalSection {...fields} />

            {mode === 'create' && !linkedUserId && (
                <Card id="section-account" className="scroll-mt-40">
                    <CardHeader>
                        <CardTitle>Resident Portal Account</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <p className="text-sm text-muted-foreground">
                            Ask the resident to enter their own password. The
                            password will be hidden and cannot be viewed by the
                            BHW.
                        </p>
                        <div className="flex items-center gap-3">
                            <Checkbox
                                id="create_account"
                                checked={data.create_account}
                                onCheckedChange={(checked) =>
                                    setData('create_account', checked === true)
                                }
                            />
                            <Label htmlFor="create_account">
                                Create Resident Portal Account
                            </Label>
                        </div>
                        {data.create_account && (
                            <div className="grid gap-4 md:grid-cols-2">
                                <Field
                                    label="Password"
                                    required
                                    error={errors.password}
                                >
                                    <PasswordInput
                                        value={data.password}
                                        onChange={(e) =>
                                            setData('password', e.target.value)
                                        }
                                        autoComplete="new-password"
                                    />
                                </Field>
                                <Field
                                    label="Confirm Password"
                                    required
                                    error={errors.password_confirmation}
                                >
                                    <PasswordInput
                                        value={data.password_confirmation}
                                        onChange={(e) =>
                                            setData(
                                                'password_confirmation',
                                                e.target.value,
                                            )
                                        }
                                        autoComplete="new-password"
                                    />
                                </Field>
                            </div>
                        )}
                    </CardContent>
                </Card>
            )}

            <AddressSection
                {...fields}
                movedLabel="This resident moved here from another place"
                residencyHint="Used to work out how many years this resident has lived here."
            />

            <ContactSection {...fields}>
                <Field
                    label={
                        data.create_account && !linkedUserId
                            ? 'Email'
                            : 'Email (optional)'
                    }
                    required={data.create_account && !linkedUserId}
                    error={errors.email}
                >
                    <Input
                        type="email"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                    />
                </Field>
                <Field label="Household" error={errors.household_id}>
                    <HouseholdPicker
                        value={data.household_id}
                        initial={households}
                        onChange={(id) =>
                            setData((current) => ({
                                ...current,
                                household_id: id,
                                is_household_leader:
                                    id === ''
                                        ? false
                                        : current.is_household_leader,
                            }))
                        }
                    />
                </Field>
                {data.household_id !== '' && (
                    <label className="flex items-start gap-2 text-sm md:col-span-3">
                        <Checkbox
                            className="mt-0.5"
                            checked={data.is_household_leader}
                            onCheckedChange={(checked) =>
                                setData('is_household_leader', checked === true)
                            }
                        />
                        <span>
                            This person is the household head
                            <span className="block text-xs text-muted-foreground">
                                The one member, 18 or older, whom the family
                                chose to represent it. Tick this only if the
                                family picked them.
                            </span>
                        </span>
                    </label>
                )}
            </ContactSection>

            <Card id="section-family" className="scroll-mt-40">
                <CardHeader>
                    <CardTitle>Family</CardTitle>
                </CardHeader>
                <CardContent className="space-y-4">
                    <p className="text-sm text-muted-foreground">
                        Choose this person&apos;s parents from the
                        barangay&apos;s records, if they are registered.
                        Children, grandchildren and siblings are worked out from
                        these, so there is no need to enter them. Leave a field
                        empty when the person is not in the records.
                    </p>
                    <div className="grid gap-4 md:grid-cols-3">
                        <Field label="Mother" error={errors.mother_resident_id}>
                            <ResidentPicker
                                label="Mother"
                                value={data.mother_resident_id}
                                initial={familyChoices}
                                onChange={(id) =>
                                    setData('mother_resident_id', id)
                                }
                                householdId={data.household_id}
                                sex="female"
                                except={resident?.id}
                                placeholder="Search by name or resident ID"
                            />
                        </Field>
                        <Field label="Father" error={errors.father_resident_id}>
                            <ResidentPicker
                                label="Father"
                                value={data.father_resident_id}
                                initial={familyChoices}
                                onChange={(id) =>
                                    setData('father_resident_id', id)
                                }
                                householdId={data.household_id}
                                sex="male"
                                except={resident?.id}
                                placeholder="Search by name or resident ID"
                            />
                        </Field>
                        <Field
                            label="Guardian (if any)"
                            error={errors.guardian_resident_id}
                        >
                            <ResidentPicker
                                label="Guardian"
                                value={data.guardian_resident_id}
                                initial={familyChoices}
                                onChange={(id) =>
                                    setData('guardian_resident_id', id)
                                }
                                householdId={data.household_id}
                                except={resident?.id}
                                placeholder="Search by name or resident ID"
                            />
                        </Field>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Guardian is for someone other than the parents who
                        raises this person, like a grandparent raising a
                        grandchild.
                    </p>
                </CardContent>
            </Card>

            <SectorsSection
                {...fields}
                hint="Tick the certified sectors below. Senior Citizen and Out-of-School Youth are detected automatically from age and education status."
            />

            <div className="flex justify-end gap-2">
                <Button asChild variant="outline" type="button">
                    <Link href={cancelTarget(resident)}>Cancel</Link>
                </Button>
                <Button type="submit" disabled={processing}>
                    {submitLabel}
                </Button>
            </div>
        </form>
    );
}

/** Where Cancel goes: the record being edited, the household "Add member" came from, or the list. */
function cancelTarget(resident?: Resident): string {
    if (resident?.id) {
        return `/residents/${resident.id}`;
    }

    if (resident?.household_id) {
        return `/households/${resident.household_id}`;
    }

    return '/residents';
}
