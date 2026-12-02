<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One person's answers to the usability questionnaire. Deliberately not linked to an account:
 * answers are reported as group results, and a name or email is given only by choice.
 *
 * @property int $id
 * @property string $role
 * @property string $barangay
 * @property string $age_group
 * @property string $device
 * @property string $web_use
 * @property list<string> $tasks
 * @property string|null $tasks_other
 * @property float $score
 * @property string|null $name
 * @property string|null $email
 * @property string|null $comments
 * @property Carbon|null $created_at
 */
class SusResponse extends Model
{
    /**
     * The standard ten statements (Brooke, 1996), in their fixed order. Never reword or reorder them.
     *
     * Statement 8 says "awkward" where the original says "cumbersome": people who are not native
     * English speakers often do not know that word (Finstad, 2006), and "awkward" is the published
     * replacement, used in the large SUS studies since (Bangor, Kortum and Miller, 2008).
     */
    public const STATEMENTS = [
        'q1' => 'I think that I would like to use resiTrack frequently.',
        'q2' => 'I found resiTrack unnecessarily complex.',
        'q3' => 'I thought resiTrack was easy to use.',
        'q4' => 'I think that I would need the support of a technical person to be able to use resiTrack.',
        'q5' => 'I found the various functions in resiTrack were well integrated.',
        'q6' => 'I thought there was too much inconsistency in resiTrack.',
        'q7' => 'I would imagine that most people would learn to use resiTrack very quickly.',
        'q8' => 'I found resiTrack very awkward to use.',
        'q9' => 'I felt very confident using resiTrack.',
        'q10' => 'I needed to learn a lot of things before I could get going with resiTrack.',
    ];

    /**
     * A Bisaya reading of each statement, printed under the English as a guide, so every respondent
     * hears the same words instead of each researcher's own translation. The English stays the
     * official wording and the answer is the same 1 to 5 either way. A draft: change it only after
     * a native speaker in the group has checked it, and keep the keys in step with STATEMENTS.
     */
    public const STATEMENTS_CEB = [
        'q1' => 'Sa akong hunahuna, gusto nako gamiton ang resiTrack kanunay.',
        'q2' => 'Para nako, ang resiTrack mas komplikado kaysa sa kinahanglan.',
        'q3' => 'Para nako, sayon ra gamiton ang resiTrack.',
        'q4' => 'Sa akong hunahuna, kinahanglan nako ang tabang sa tawo nga hanas sa teknolohiya aron magamit nako ang resiTrack.',
        'q5' => 'Para nako, ang lain-laing bahin sa resiTrack maayo ang pagkahiusa.',
        'q6' => 'Para nako, daghan kaayo og dili magkapareho o dili magkatugma sa resiTrack.',
        'q7' => 'Sa akong tan-aw, kadaghanan sa mga tawo dali ra makakat-on sa paggamit sa resiTrack.',
        'q8' => 'Para nako, hasol kaayo gamiton ang resiTrack.',
        'q9' => 'Kumpiyansa kaayo ko samtang naggamit sa resiTrack.',
        'q10' => 'Daghan pa kog kinahanglan tun-an una ko makasugod og gamit sa resiTrack.',
    ];

    public const SCALE = [1 => 'Strongly Disagree', 2 => 'Disagree', 3 => 'Neutral', 4 => 'Agree', 5 => 'Strongly Agree'];

    public const SCALE_CEB = [1 => 'Dili gyud ko uyon', 2 => 'Dili ko uyon', 3 => 'Tunga-tunga', 4 => 'Uyon ko', 5 => 'Uyon gyud ko'];

    public const ROLES = [
        'resident' => 'Resident',
        'staff' => 'Barangay staff (Barangay Health Worker, Secretary or Admin)',
        'agency' => 'Partner agency officer',
    ];

    public const AGE_GROUPS = ['18_24' => '18 to 24', '25_39' => '25 to 39', '40_59' => '40 to 59', '60_up' => '60 and above'];

    public const DEVICES = ['phone' => 'Phone', 'tablet' => 'Tablet', 'computer' => 'Computer or laptop', 'watched' => 'I only watched the demo'];

    public const WEB_USE = ['daily' => 'Daily', 'weekly_many' => 'Several times a week', 'weekly' => 'Once a week', 'rarely' => 'Rarely'];

    /**
     * The device answer of someone who did not use resiTrack themselves. Their answers are kept and
     * shown, but left out of every score: the scale is for people who used the system.
     */
    public const WATCHED = 'watched';

    /** Chosen instead of one of the barangays in the database. */
    public const OTHER_BARANGAYS = ['Another barangay', 'Not applicable (city-wide or agency)'];

    /** What each kind of user may have tried. */
    public const TASKS = [
        'resident' => [
            'registered' => 'Registered online and sent my form with my ID',
            'profile' => 'Viewed or updated My Profile',
            'my_id' => 'Opened My ID (digital ID card with QR code)',
            'household' => 'Viewed My Household',
            'programs' => 'Viewed or applied to a program',
            'certificate' => 'Requested a certificate',
            'concern' => 'Reported a concern',
            'announcements' => 'Read announcements or notifications',
            'language' => 'Changed the language or used read aloud',
        ],
        'staff' => [
            'resident' => 'Registered or updated a resident',
            'household' => 'Registered or updated a household',
            'search' => 'Searched or filtered residents and households',
            'review' => 'Reviewed an online registration',
            'sectors' => 'Verified sector lists (senior, PWD, solo parent and others)',
            'duplicates' => 'Checked a possible duplicate record',
            'desk' => 'Handled a certificate request or a concern',
            'announcement' => 'Posted an announcement',
            'reports' => 'Viewed the dashboard or made a report',
            'recovery' => 'Helped someone recover their account',
        ],
        'agency' => [
            'program' => 'Created or edited a program',
            'applications' => 'Reviewed applications',
            'beneficiaries' => 'Viewed beneficiaries',
            'schedule' => 'Set a claim schedule',
            'scan' => 'Scanned a resident\'s ID',
            'claim' => 'Recorded a claim',
        ],
    ];

    protected $fillable = [
        'answer_key', 'role', 'barangay', 'age_group', 'device', 'web_use', 'tasks', 'tasks_other',
        'q1', 'q2', 'q3', 'q4', 'q5', 'q6', 'q7', 'q8', 'q9', 'q10', 'score', 'name', 'email', 'comments',
    ];

    protected function casts(): array
    {
        return [
            'tasks' => 'array',
            'score' => 'float',
            ...array_fill_keys(array_keys(self::STATEMENTS), 'integer'),
        ];
    }

    /** Always from the answers, whatever was sent. */
    protected static function booted(): void
    {
        static::saving(function (SusResponse $response): void {
            $response->score = $response->computedScore();
        });
    }

    /** Odd statements are positive (answer minus 1), even ones negative (5 minus answer); the sum times 2.5. */
    public function computedScore(): float
    {
        $points = 0;

        foreach (array_keys(self::STATEMENTS) as $index => $question) {
            $answer = (int) $this->getAttribute($question);
            $points += $index % 2 === 0 ? $answer - 1 : 5 - $answer;
        }

        return $points * 2.5;
    }

    public function countsInScore(): bool
    {
        return $this->device !== self::WATCHED;
    }

    /** @return list<string> */
    public function taskLabels(): array
    {
        $labels = array_values(array_intersect_key(self::TASKS[$this->role] ?? [], array_flip($this->tasks)));

        return $this->tasks_other !== null ? [...$labels, 'Other: '.$this->tasks_other] : $labels;
    }
}
