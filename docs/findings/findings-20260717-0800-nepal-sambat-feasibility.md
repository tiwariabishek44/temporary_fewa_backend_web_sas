# Findings — Nepal Sambat (नेपाल संवत्) feasibility for the public navbar

- **Date:** 2026-07-17
- **Context:** The `dda` public-navbar variant renders AD + Bikram Sambat + a live NPT clock. Request: add Nepal Sambat.
- **Status:** Research only. No code written, no branch, no dependency added.

## Recommendation: do not build it (as specified)

For a decorative navbar date, the correctness risk of the **lunar** Nepal Sambat is disproportionate to the value. One condition reverses this — see "Reversal condition".

## 1. There are TWO Nepal Sambats

This is the single most important finding, and it was missing from the original framing.

| | Traditional (lunar) | Solar Nepal Sambat |
|---|---|---|
| Basis | Lunisolar, tithi-based | Fixed arithmetic months |
| Introduced | Historic (epoch 879 CE) | **2020-10-20**, by four Newa activists |
| Month lengths | Astronomical | `30×5, 29\|30, 31×6` |
| Leap rule | Intercalary (Analā) + skipped (Nhalā) months | `gregorian_leap(Y + 880)` |
| New year | Mha Puja (shifts vs. Gregorian) | Kachhalā 1 ≡ **20 October**, permanently |
| Day boundary | **Sunrise** (~05:15–06:45 NPT) | Civil midnight |
| Implementable? | Effectively no (see §2) | **Yes — trivially and exactly** |

Solar NS was prototyped in ~40 lines of PHP and **reproduces all 12 published month boundaries in both common and leap years, with zero drift over 120 years**. Exact, dependency-free, never expires.

**But solar ≠ lunar.** On Mha Puja (2024-11-02) the solar calendar reads **Kachhalā 14**. They have different new years. Shipping solar NS while the audience means lunar NS is *correct code, wrong artifact*.

## 2. No lunar implementation exists to adopt; the only runnable one is provably wrong

- **Packagist: zero.** **npm: zero.** (The npm package named `nepali-sambat` is a *Bikram Sambat* datepicker — a naming trap.)
- Everything that exists is unstarred GitHub; **4 of 5 carry no license at all**.
- The sole runnable candidate (`ItsMilann/nepal-sambat`, 3 stars) was installed and executed. It is broken two independent ways:
  1. **Year is wrong** — provable with no external oracle: its year increments in mid-April/May, which is the *Bikram Sambat* new year, ~6 months early. Its own outputs self-contradict.
  2. **Month is wrong on New Year's Day itself** — returns Kaulā on verified Mha Puja 2024-11-02; must be Kachhalā. Intermittent: correct today, wrong in November.
  3. Its README example output is fabricated.
- The authoritative algorithm exists (Ranjitkar/Spiralogics, 12pp, Meeus-based) but the reference implementation is **proprietary** and its API 404s on every endpoint.

## 3. The intercalary month is load-bearing *right now*

The reviewer deriving today's month by hand got **Gunlā** and concluded nepalsambat.com was wrong. It wasn't — the **Analā** (intercalary month) had been forgotten.

**Adhik Maas 2026 runs 17 May – 14 Jun**, so **NS 1146 — the ship year — contains an intercalary month** that shifts the display by a full month. The one existing implementation admits in its TODOs that it handles neither leap nor skip months.

> If a careful reviewer working from primary sources gets it wrong on the first attempt, unvalidated code rendering on every page will be wrong silently.

## 4. Corrections to common assumptions

- **Sunrise boundary is real, and worse than "a timezone problem."** Pinned to Kaal Bhairab, Hanuman Dhoka. The lunar day rolls at ~05:15–06:45 NPT — so **neither** UTC **nor** `now('Asia/Kathmandu')->startOfDay()` is correct. Two traps, not one. (Solar NS is unaffected — civil midnight.)
- **A lunar NS date cannot mirror `NepaliCalendar::toBs()`'s contract.** Its shape is `YYYY.MMmP.DDdw` — month-type, paksha, tithi, tithi-type. **Days repeat and vanish.** Any `{year, month, day}` return type would structurally misrepresent the calendar.
- **The epoch "contradiction" is not one:** 20 Oct 879 (Julian) and 24 Oct 879 (proleptic Gregorian) are the same day — both compute to JD 2042404.5. "Correcting" one to the other injects a silent 4-day error.
- **"Intercalary every 3 years" is folk simplification** — the source paper says so explicitly (NS 1103 had one after 4 months). Real rule: two new moons within one 30° solar segment. There is also **Nhalā**, a *skipped* month; the paper calls getting Analā + Nhalā right "the success or failure of the algorithm."

## 5. Reversal condition

If DDA asks for **Solar Nepal Sambat by name**, it becomes a good, cheap, safe build (~0.5–1 day):

- `NepalSambat.php` + `NepalSambatFormatter.php` in `app/Support/Calendar/`, alongside the existing BS classes
- `MIN_YEAR = 1141` as a hard floor with real meaning — solar NS did not exist before 2020, so `null` there isn't "out of range", it's nonsense
- Month names **pinned in code**, per `BsDateFormatter`'s existing precedent
- Encode the leap **rule**, not the published list (which contradicts itself at 1200/1220)
- Label it **सौर्यमान** so it is not mistaken for the traditional calendar

What should **not** happen is inferring "they want Nepal Sambat" and quietly shipping the variant that happens to be easy.

## Confidence

- **High** — mechanics and library survey (verified by execution against primary sources)
- **High** — the existing lunar implementation is broken (proved two independent ways)
- **Medium** — the cultural-adoption judgement. That is a product call, not a technical one.

## Next step

Ask DDA which calendar they mean. The answer decides everything:
- "Solar Nepal Sambat / सौर्यमान" → build it, ~0.5–1 day, exact and safe
- "Nepal Sambat" meaning the traditional Mha Puja calendar → do not build; no trustworthy source exists
