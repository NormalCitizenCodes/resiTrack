<?php

namespace App\Services;

use App\Models\Resident;
use Illuminate\Support\Collection;

/**
 * Family relationships, worked out from the three links staff record on a resident: mother,
 * father and guardian. Children, grandchildren, siblings, in-laws and the rest are never
 * stored, so they can never disagree with those links, and they stay right when the
 * household picks a new leader.
 */
class FamilyTies
{
    /**
     * Each member's relationship to the household leader ("Daughter", "Grandson", "In their care").
     * With no leader, or nothing linking a member to the leader, it says how the member is linked
     * to someone else in the household instead ("Child of Ana"). Null when nothing links them.
     *
     * @param  Collection<int, Resident>  $members
     * @return array<int, string|null> keyed by resident id
     */
    public function householdLabels(Collection $members, ?int $leaderId): array
    {
        $people = $this->people($members);
        $inHousehold = $members->pluck('id')->all();

        $labels = [];
        foreach ($members as $member) {
            $labels[$member->id] = ($leaderId !== null ? $this->relation($people, $member->id, $leaderId) : null)
                ?? $this->localLink($people, $member->id, $inHousehold);
        }

        return $labels;
    }

    /**
     * A resident's close family for their profile: parents and guardian from their own links,
     * grandparents through their parents, and children, grandchildren, people in their care
     * and siblings from everyone else's.
     *
     * @return array{mother: Resident|null, father: Resident|null, guardian: Resident|null, grandparents: Collection<int, Resident>, children: Collection<int, Resident>, grandchildren: Collection<int, Resident>, wards: Collection<int, Resident>, siblings: Collection<int, Resident>}
     */
    public function closeFamily(Resident $resident): array
    {
        $columns = ['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'sex', 'date_of_birth', 'barangay_id', 'is_active', 'mother_resident_id', 'father_resident_id'];
        $resident->loadMissing(['mother:'.implode(',', $columns), 'father:'.implode(',', $columns), 'guardian:'.implode(',', $columns)]);
        $parents = array_values(array_filter([$resident->mother_resident_id, $resident->father_resident_id]));
        $grandparents = array_values(array_filter([
            $resident->mother?->mother_resident_id, $resident->mother?->father_resident_id,
            $resident->father?->mother_resident_id, $resident->father?->father_resident_id,
        ]));
        $childrenOf = fn (array $ids) => Resident::query()
            ->where(fn ($q) => $q->whereIn('mother_resident_id', $ids)->orWhereIn('father_resident_id', $ids))
            ->orderBy('date_of_birth')
            ->get($columns);
        $children = $childrenOf([$resident->id]);

        return [
            'mother' => $resident->mother,
            'father' => $resident->father,
            'guardian' => $resident->guardian,
            'grandparents' => $grandparents === [] ? new Collection : Resident::query()->whereIn('id', $grandparents)->orderBy('date_of_birth')->get($columns),
            'children' => $children,
            'grandchildren' => $children->isEmpty() ? new Collection : $childrenOf($children->pluck('id')->all()),
            'wards' => Resident::query()->where('guardian_resident_id', $resident->id)->orderBy('date_of_birth')->get($columns),
            'siblings' => $parents === [] ? new Collection : $childrenOf($parents)->reject(fn (Resident $sibling) => $sibling->id === $resident->id)->values(),
        ];
    }

    /**
     * The members and the people their links point to (who may live elsewhere), as plain rows.
     *
     * @param  Collection<int, Resident>  $members
     * @return array<int, array{mother: int|null, father: int|null, guardian: int|null, sex: string|null, first: string}>
     */
    private function people(Collection $members): array
    {
        $row = fn (Resident $r) => [
            'mother' => $r->mother_resident_id,
            'father' => $r->father_resident_id,
            'guardian' => $r->guardian_resident_id,
            'sex' => $r->sex,
            'first' => (string) $r->first_name,
        ];

        $people = $members->mapWithKeys(fn (Resident $r) => [$r->id => $row($r)])->all();

        $outside = $members
            ->flatMap(fn (Resident $r) => [$r->mother_resident_id, $r->father_resident_id, $r->guardian_resident_id])
            ->filter(fn ($id) => $id !== null && ! isset($people[$id]))
            ->unique()
            ->values();

        if ($outside->isNotEmpty()) {
            Resident::query()
                ->whereIn('id', $outside)
                ->get(['id', 'first_name', 'sex', 'mother_resident_id', 'father_resident_id', 'guardian_resident_id'])
                ->each(function (Resident $r) use (&$people, $row) {
                    $people[$r->id] = $row($r);
                });
        }

        return $people;
    }

    /**
     * What $member is to $anchor, in the words a barangay form uses, or null if the links do not say.
     *
     * @param  array<int, array{mother: int|null, father: int|null, guardian: int|null, sex: string|null, first: string}>  $people
     */
    private function relation(array $people, int $member, int $anchor): ?string
    {
        if ($member === $anchor) {
            return 'Household head';
        }

        $parents = fn (int $id) => isset($people[$id]) ? array_values(array_filter([$people[$id]['mother'], $people[$id]['father']])) : [];
        $isParent = fn (int $parent, int $child) => in_array($parent, $parents($child), true);
        $siblings = fn (int $a, int $b) => $a !== $b && array_intersect($parents($a), $parents($b)) !== [];
        $coParents = function (int $a, int $b) use ($people, $parents) {
            if ($a === $b) {
                return false;
            }
            foreach (array_keys($people) as $child) {
                $p = $parents($child);
                if (in_array($a, $p, true) && in_array($b, $p, true)) {
                    return true;
                }
            }

            return false;
        };
        $sex = $people[$member]['sex'] ?? null;
        $word = fn (string $female, string $male, string $either) => $sex === 'female' ? $female : ($sex === 'male' ? $male : $either);

        if ($isParent($member, $anchor)) {
            return $word('Mother', 'Father', 'Parent');
        }
        if ($isParent($anchor, $member)) {
            return $word('Daughter', 'Son', 'Child');
        }
        foreach ($parents($member) as $p) {
            if ($isParent($anchor, $p)) {
                return $word('Granddaughter', 'Grandson', 'Grandchild');
            }
        }
        foreach ($parents($anchor) as $p) {
            if ($isParent($member, $p)) {
                return $word('Grandmother', 'Grandfather', 'Grandparent');
            }
        }
        if ($siblings($member, $anchor)) {
            return $word('Sister', 'Brother', 'Sibling');
        }
        foreach ($parents($member) as $p) {
            if ($siblings($p, $anchor)) {
                return $word('Niece', 'Nephew', 'Niece or nephew');
            }
        }
        foreach ($parents($anchor) as $p) {
            if ($siblings($member, $p)) {
                return $word('Aunt', 'Uncle', 'Aunt or uncle');
            }
        }
        // Blood relationships say more, so being in someone's care only shows when there is none.
        if (($people[$member]['guardian'] ?? null) === $anchor) {
            return 'In their care';
        }
        if (($people[$anchor]['guardian'] ?? null) === $member) {
            return 'Guardian';
        }
        if ($coParents($member, $anchor)) {
            return 'Spouse or partner';
        }
        foreach (array_keys($people) as $child) {
            if ($isParent($anchor, $child) && $coParents($member, $child)) {
                return $word('Daughter-in-law', 'Son-in-law', 'Child-in-law');
            }
            if ($isParent($member, $child) && $coParents($child, $anchor)) {
                return $word('Mother-in-law', 'Father-in-law', 'Parent-in-law');
            }
        }

        return null;
    }

    /**
     * How a member is linked to someone else in the same household, when there is no leader to describe them by.
     *
     * @param  array<int, array{mother: int|null, father: int|null, guardian: int|null, sex: string|null, first: string}>  $people
     * @param  array<int, int>  $inHousehold
     */
    private function localLink(array $people, int $member, array $inHousehold): ?string
    {
        $me = $people[$member];
        // The first name of a linked person who lives in this household, or null.
        $here = fn (?int $id): ?string => $id !== null && in_array($id, $inHousehold, true) && isset($people[$id]) ? $people[$id]['first'] : null;
        $word = fn (string $female, string $male, string $either) => $me['sex'] === 'female' ? $female : ($me['sex'] === 'male' ? $male : $either);

        foreach (['mother', 'father'] as $parent) {
            $name = $here($me[$parent]);
            if ($name !== null) {
                return $word('Daughter', 'Son', 'Child').' of '.$name;
            }
        }
        $guardian = $here($me['guardian']);
        if ($guardian !== null) {
            return 'In '.$guardian."'s care";
        }

        $children = array_values(array_filter($inHousehold, fn (int $other) => in_array($member, [$people[$other]['mother'], $people[$other]['father']], true)));
        if ($children !== []) {
            return $word('Mother', 'Father', 'Parent').' of '.$this->names($people, $children);
        }
        $wards = array_values(array_filter($inHousehold, fn (int $other) => $people[$other]['guardian'] === $member));
        if ($wards !== []) {
            return 'Guardian of '.$this->names($people, $wards);
        }

        return null;
    }

    /**
     * "Ana", "Ana and Jun", or "Ana, Jun and 2 more".
     *
     * @param  array<int, array{mother: int|null, father: int|null, guardian: int|null, sex: string|null, first: string}>  $people
     * @param  array<int, int>  $ids
     */
    private function names(array $people, array $ids): string
    {
        $first = array_map(fn (int $id) => $people[$id]['first'], array_slice($ids, 0, 2));
        $more = count($ids) - count($first);

        if ($more > 0) {
            return implode(', ', $first)." and {$more} more";
        }

        return implode(' and ', $first);
    }
}
