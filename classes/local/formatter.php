<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

// phpcs:disable moodle.Strings.ForbiddenStrings.Found -- backticks are this filter's literal-text syntax, not shell commands.

namespace filter_chemformula\local;

/**
 * Pure chemistry formula/equation detector and formatter.
 *
 * Ported from the tiny_chemformula TinyMCE plugin's amd/src/formatter.js,
 * which this filter's conversion logic replaces. Takes plain text and
 * returns HTML with chemical formulas and equations marked up
 * (subscripts, superscripts, isotope notation, arrows, and scientific
 * notation such as "6.02E23" or "6.02x10^23"). Anything that does not
 * fully and unambiguously resolve against the real periodic table is
 * left untouched (HTML-escaped, but otherwise unchanged).
 *
 * This class has no dependency on the DOM or the rest of Moodle: it is a
 * pure function of its input, callable directly and unit-testable in
 * isolation. {@see \filter_chemformula\text_filter} is what wires it up
 * to actual page content via DOMDocument.
 *
 * @package    filter_chemformula
 * @copyright  2026 Moodle
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class formatter {
    /** @var string[] Single-letter IUPAC element symbols. */
    private const ELEMENTS_1 = [
        'H', 'B', 'C', 'N', 'O', 'F', 'P', 'S', 'K', 'V', 'Y', 'I', 'W', 'U',
    ];

    /** @var string[] Two-letter (Titlecase) IUPAC element symbols. */
    private const ELEMENTS_2 = [
        'He', 'Li', 'Be', 'Ne', 'Na', 'Mg', 'Al', 'Si', 'Cl', 'Ar', 'Ca',
        'Sc', 'Ti', 'Cr', 'Mn', 'Fe', 'Co', 'Ni', 'Cu', 'Zn', 'Ga', 'Ge',
        'As', 'Se', 'Br', 'Kr', 'Rb', 'Sr', 'Zr', 'Nb', 'Mo', 'Tc', 'Ru',
        'Rh', 'Pd', 'Ag', 'Cd', 'In', 'Sn', 'Sb', 'Te', 'Xe', 'Cs', 'Ba',
        'La', 'Ce', 'Pr', 'Nd', 'Pm', 'Sm', 'Eu', 'Gd', 'Tb', 'Dy', 'Ho',
        'Er', 'Tm', 'Yb', 'Lu', 'Hf', 'Ta', 'Re', 'Os', 'Ir', 'Pt', 'Au',
        'Hg', 'Tl', 'Pb', 'Bi', 'Po', 'At', 'Rn', 'Fr', 'Ra', 'Ac', 'Th',
        'Pa', 'Np', 'Pu', 'Am', 'Cm', 'Bk', 'Cf', 'Es', 'Fm', 'Md', 'No',
        'Lr', 'Rf', 'Db', 'Sg', 'Bh', 'Hs', 'Mt', 'Ds', 'Rg', 'Cn', 'Nh',
        'Fl', 'Mc', 'Lv', 'Ts', 'Og',
    ];

    /**
     * @var array<string, int> Atomic number (proton count) for every
     * recognised element symbol. Used to check whether a candidate mass
     * number is physically possible for that element (mass number can
     * never be less than atomic number), which is what distinguishes
     * genuine isotope notation from an element symbol followed by a
     * numeric ionic charge in the same "Element-digits" shape.
     */
    private const ATOMIC_NUMBERS = [
        'H' => 1, 'He' => 2, 'Li' => 3, 'Be' => 4, 'B' => 5, 'C' => 6, 'N' => 7, 'O' => 8,
        'F' => 9, 'Ne' => 10, 'Na' => 11, 'Mg' => 12, 'Al' => 13, 'Si' => 14, 'P' => 15,
        'S' => 16, 'Cl' => 17, 'Ar' => 18, 'K' => 19, 'Ca' => 20, 'Sc' => 21, 'Ti' => 22,
        'V' => 23, 'Cr' => 24, 'Mn' => 25, 'Fe' => 26, 'Co' => 27, 'Ni' => 28, 'Cu' => 29,
        'Zn' => 30, 'Ga' => 31, 'Ge' => 32, 'As' => 33, 'Se' => 34, 'Br' => 35, 'Kr' => 36,
        'Rb' => 37, 'Sr' => 38, 'Y' => 39, 'Zr' => 40, 'Nb' => 41, 'Mo' => 42, 'Tc' => 43,
        'Ru' => 44, 'Rh' => 45, 'Pd' => 46, 'Ag' => 47, 'Cd' => 48, 'In' => 49, 'Sn' => 50,
        'Sb' => 51, 'Te' => 52, 'I' => 53, 'Xe' => 54, 'Cs' => 55, 'Ba' => 56, 'La' => 57,
        'Ce' => 58, 'Pr' => 59, 'Nd' => 60, 'Pm' => 61, 'Sm' => 62, 'Eu' => 63, 'Gd' => 64,
        'Tb' => 65, 'Dy' => 66, 'Ho' => 67, 'Er' => 68, 'Tm' => 69, 'Yb' => 70, 'Lu' => 71,
        'Hf' => 72, 'Ta' => 73, 'W' => 74, 'Re' => 75, 'Os' => 76, 'Ir' => 77, 'Pt' => 78,
        'Au' => 79, 'Hg' => 80, 'Tl' => 81, 'Pb' => 82, 'Bi' => 83, 'Po' => 84, 'At' => 85,
        'Rn' => 86, 'Fr' => 87, 'Ra' => 88, 'Ac' => 89, 'Th' => 90, 'Pa' => 91, 'U' => 92,
        'Np' => 93, 'Pu' => 94, 'Am' => 95, 'Cm' => 96, 'Bk' => 97, 'Cf' => 98, 'Es' => 99,
        'Fm' => 100, 'Md' => 101, 'No' => 102, 'Lr' => 103, 'Rf' => 104, 'Db' => 105,
        'Sg' => 106, 'Bh' => 107, 'Hs' => 108, 'Mt' => 109, 'Ds' => 110, 'Rg' => 111,
        'Cn' => 112, 'Nh' => 113, 'Fl' => 114, 'Mc' => 115, 'Lv' => 116, 'Ts' => 117,
        'Og' => 118,
    ];

    /** @var string[] State labels that must be recognised and left completely unstyled. */
    private const STATE_LABELS = ['(aq)', '(s)', '(l)', '(g)'];

    /**
     * @var string Placeholder symbol for an unknown element in isotope and
     * nuclear symbol notation, e.g. "235/92X" or "X-235", as used in
     * "identify element X" problems. Not a real element symbol, so it is
     * only ever recognised in these two notations, never as part of an
     * ordinary formula.
     */
    private const UNKNOWN_ELEMENT_PLACEHOLDER = 'X';

    /**
     * @var string[] Subatomic particle symbols recognised in nuclear symbol
     * notation (mass/atomic-number/symbol), e.g. "0/-1e" (beta particle),
     * "1/0n" (neutron), "1/1p" (proton). Unlike element symbols these are
     * lowercase and have no entry in the atomic-number tables, so they are
     * checked separately from {@see self::ELEMENTS_1} / {@see self::ELEMENTS_2}.
     */
    private const PARTICLE_SYMBOLS = ['e', 'n', 'p'];

    /**
     * @var string Full nuclear symbol notation, caret already stripped: mass
     * number (or "?"), "/", atomic number (or "?", may be signed), then an
     * element symbol with an optional charge ("238/92U", "37/17Cl-",
     * "56/26Fe3+") or a bare particle symbol with no charge ("0/-1e").
     * Groups: 1 mass, 2 atomic number, 3 element, 4 charge, 5 particle.
     */
    private const NUCLEAR_SYMBOL_PATTERN =
        '/^(\d+|\?)\/([-+]?\d+|\?)(?:([A-Z][a-z]?)(\d+[+\-]|[+\-]\d*)?|([enp]))$/';

    /**
     * @var string A subatomic particle written with its charge, as in a
     * half-reaction or an atom-structure question: "e^-" (electron),
     * "p^+" (proton), "n^0" (neutron). The caret is required, so ordinary
     * words and hyphens ("e-mail", "n0") are left alone.
     */
    private const CHARGED_PARTICLE_PATTERN = '/^([(\[]*)([enp])\^(-|\+|0)([)\]]*)$/';

    /** @var string Reaction arrow shorthand, longest alternatives first. */
    private const ARROW_PATTERN = '/<=>|<->|-->|->/';

    /**
     * @var string Hydrate shorthand: a "." used as the hydrate separator, e.g.
     * "CuSO4.5H2O" or "CaSO4 . 2H2O". Captures the whole word before the
     * dot (checked by {@see convert_hydrate_dots} to be a real formula, so
     * "The end. H2O" is left alone), the separator, and an optional small
     * coefficient immediately followed by "H2O".
     */
    private const HYDRATE_DOT_PATTERN =
        '/(?<![A-Za-z0-9()\[\]])([A-Za-z0-9()\[\]]+)(\s*\.\s*)((?:\d{1,2}|x)?H2O)\b/';

    /**
     * @var string Where {@see split_glued_pieces} cuts a span: around a
     * "[...]" group, around a "/", and after a lowercase prefix before a
     * bracket (a function or quantity name such as "log" or "n").
     */
    private const GLUED_SEPARATOR_PATTERN = '/(\[[^\[\]]*\]|\/|^-?[a-z]+(?=[(\[]))/';

    /** @var string A candidate span: a maximal run of characters a chemistry token could be made of. */
    private const CANDIDATE_PATTERN = '/[A-Za-z0-9()\[\]+\-^\/?]+/';

    /**
     * @var string printf template for the sentinel that stands in for a
     * pre-rendered scientific-notation region while the candidate-span
     * scanner runs. The "\x02" (SUB control byte) delimiters cannot occur
     * in real editor content, and the "sci<n>" body is plain lowercase so
     * the scanner treats it as an ordinary unrecognised word and leaves it
     * alone; {@see restore_scientific_notation} then swaps the real HTML
     * back in. See {@see extract_scientific_notation} for why the region
     * has to be lifted out rather than converted in place.
     */
    private const SCINOTATION_SENTINEL = "\x02sci%d\x02";

    /**
     * @var string Scientific notation written with an "E", e.g. "6.02E23",
     * "6.02e23", "1.6e-19". A digit is required immediately before the
     * "e" so element symbols that contain one (Fe, Ne, Se, Te, ...) can
     * never match, and the surrounding lookarounds keep it from firing
     * inside a longer word or a formula token. A full stop straight after
     * it is fine (the end of a sentence); only a decimal digit after a "."
     * blocks it, e.g. "10^5.5".
     */
    private const SCINOTATION_E_PATTERN = '/(?<![\w.])(\d+(?:\.\d+)?)[eE]([+-]?\d+)(?!\w|\.\d)/';

    /**
     * @var string Scientific notation written out explicitly, e.g.
     * "6.02x10^23", "6.02 * 10^23", "6.02 x 10^-19". Whitespace around the
     * multiplication sign is optional; the sign itself may be "x", "X",
     * "*", "\u{00D7}" or "\u{00B7}".
     */
    private const SCINOTATION_TIMES_PATTERN =
        '/(?<![\w.])(\d+(?:\.\d+)?)\s*[xX*\x{00B7}\x{00D7}\x{22C5}]\s*10\s*\^\s*([+-]?\d+(?:\.\d+)?)(?!\w|\.\d)/u';

    /**
     * @var string A thermodynamic quantity with a subscript label, e.g.
     * "ΔH°f", "ΔHf°", "ΔG°rxn", "ΔHvap", "ΔS°surr". The delta may be the
     * Greek capital (U+0394) or the look-alike increment sign (U+2206),
     * which is rendered as the Greek letter. The degree sign may sit before
     * or after the label (not both); it is always rendered before it. The
     * label must end the word, so "ΔHfus" is "fus", not "f" + "us".
     */
    private const THERMO_SYMBOL_PATTERN =
        '/[\x{0394}\x{2206}]([HGSE])(\x{00B0}?)(lattice|comb|soln|surr|univ|vap|fus|sub|sys|hyd|rxn|f)(\x{00B0}?)(?![A-Za-z])/u';

    /**
     * @var string An equilibrium constant with a subscript label, as a
     * whole word: "Ka", "Kb", "Kc", "Kp", "Kw", "Ksp", "Keq", "Kf", with an
     * optional step number ("Ka1", "Ka2") and an optional "p" prefix
     * ("pKa"). Formulas such as "KF" or "KCl" never match: the label is
     * lowercase and nothing may follow it.
     */
    private const EQUILIBRIUM_CONSTANT_PATTERN = '/(?<![A-Za-z0-9])(p?)K(sp|eq|a|b|c|p|w|f)([1-3]?)(?![A-Za-z0-9])/';

    /**
     * @var string A kinetics symbol with a subscript, as a whole word:
     * "Ea" (activation energy) and "t1/2" (half-life).
     */
    private const KINETICS_SYMBOL_PATTERN = '/(?<![A-Za-z0-9_{])(?:E(a)(?![A-Za-z0-9_])|t(1\/2)(?![A-Za-z0-9_\/]))/';

    /**
     * @var string A caret left over after every chemistry rule has run, with
     * its exponent: a rate-law order ("[A]^2"), a unit power ("M^-1",
     * "cm^3"), a plain power ("2^6", "(1/2)^3") or a charge on a placeholder
     * letter ("R^+") or a one-letter exponent ("[A]^m", "3^n"). The caret
     * means "superscript starts here" everywhere.
     */
    private const LEFTOVER_CARET_PATTERN =
        '/(?<=[^\s^])\^([+\-\x{2212}]?\d+(?:\.\d+)?[+\-\x{2212}]?|[+\-\x{2212}]|[a-z])(?![\w^{]|\.\d)/u';

    /**
     * @var string An underscore subscript after a closing bracket:
     * "[A]_0", "[A]_t", "(aq)_x". The subscript is 1-3 digits, 1-3 letters or "1/2".
     */
    private const BRACKET_SUBSCRIPT_PATTERN = '/(?<=[\]\)])_(\d{1,3}|[A-Za-z]{1,3}|1\/2)(?![A-Za-z0-9_\/])/';

    /**
     * @var string An underscore subscript after a one- or two-letter symbol
     * standing on its own: "k_2", "E_a", "t_1/2", "k_obs". Longer words
     * ("file_name") are left alone.
     */
    private const SYMBOL_SUBSCRIPT_PATTERN =
        '/(?<![A-Za-z0-9_&;])([A-Za-z]{1,2})_(\d{1,3}|[A-Za-z]{1,3}|1\/2)(?![A-Za-z0-9_\/])/';

    /** @var string A bare power of ten with no mantissa, e.g. "10^23", "10^-3". */
    private const SCINOTATION_POWER_PATTERN = '/(?<![\w.])10\s*\^\s*([+-]?\d+(?:\.\d+)?)(?!\w|\.\d)/';

    /**
     * @var string An author-marked literal: text wrapped in a pair of
     * backticks on one line, e.g. "`PS5`" or "`6.02x10^23`", is shown
     * exactly as typed with the backticks removed - an inline escape hatch
     * for one-off false positives. An unpaired backtick is left alone.
     */
    private const LITERAL_PATTERN = '/`([^`\r\n]+)`/';

    /** @var string {@see literal_mask()} marker: ordinary text. */
    public const MASK_TEXT = 't';

    /** @var string {@see literal_mask()} marker: inside a backtick literal. */
    public const MASK_LITERAL = 'l';

    /** @var string {@see literal_mask()} marker: a literal's backtick, which is dropped. */
    public const MASK_DELIMITER = 'd';

    /**
     * Detect chemical formulas and equations in plain text and return
     * HTML with them formatted (subscripts, superscripts, isotope
     * notation, reaction arrows and scientific notation). Anything that
     * does not fully and unambiguously resolve against the real periodic
     * table is left untouched, as is anything the author wrapped in
     * backticks (see {@see LITERAL_PATTERN}).
     *
     * @param string $text plain text input.
     * @param array<string, string> $overrides admin-configured exact-match
     *        overrides (see {@see parse_overrides}): candidate span => the
     *        HTML to use verbatim instead of the automatic rules. Checked
     *        before automatic detection, so an override can either force a
     *        specific rendering or (by mapping a token to itself) exempt it
     *        from automatic conversion entirely.
     * @param ?string $literalmask the {@see literal_mask()} to apply to
     *        $text, when backticks were paired over a wider context than
     *        $text alone; computed from $text itself if omitted.
     * @return string HTML output.
     */
    public static function format(string $text, array $overrides = [], ?string $literalmask = null): string {
        if ($text === '') {
            return '';
        }

        // Split out the author's backtick-quoted literals first, so nothing
        // inside them can take part in any conversion (including patterns
        // that would otherwise straddle the boundary, like a hydrate dot).
        $mask = $literalmask ?? self::literal_mask($text);
        $output = '';
        $length = strlen($text);
        for ($start = 0; $start < $length; $start = $end) {
            $kind = $mask[$start];
            $end = $start + strspn($mask, $kind, $start);
            $part = substr($text, $start, $end - $start);
            if ($kind === self::MASK_TEXT) {
                $output .= self::format_segment($part, $overrides);
            } else if ($kind === self::MASK_LITERAL) {
                $output .= self::escape_html($part);
            }
            // A MASK_DELIMITER backtick is dropped from the output.
        }
        return $output;
    }

    /**
     * Classify every byte of $text as ordinary text, the interior of a
     * backtick literal, or one of that literal's backtick delimiters (see
     * {@see LITERAL_PATTERN}).
     *
     * Exposed so a caller holding text split across several pieces - e.g.
     * the text nodes either side of an inline tag in
     * "`<em>2.5x10^-3`</em>" - can pair backticks over the concatenated
     * text and pass each piece its own slice of the mask to {@see format()}.
     *
     * @param string $text
     * @return string one {@see MASK_TEXT}, {@see MASK_LITERAL} or
     *         {@see MASK_DELIMITER} character per byte of $text.
     */
    public static function literal_mask(string $text): string {
        $mask = str_repeat(self::MASK_TEXT, strlen($text));
        if (preg_match_all(self::LITERAL_PATTERN, $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as [$literal, $offset]) {
                $length = strlen($literal);
                $mask = substr_replace(
                    $mask,
                    self::MASK_DELIMITER . str_repeat(self::MASK_LITERAL, $length - 2) . self::MASK_DELIMITER,
                    $offset,
                    $length
                );
            }
        }
        return $mask;
    }

    /**
     * Format a stretch of text that contains no backtick literal; see
     * {@see format()}.
     *
     * @param string $text
     * @param array<string, string> $overrides
     * @return string HTML output.
     */
    private static function format_segment(string $text, array $overrides): string {
        if ($text === '') {
            return '';
        }

        $prepared = self::convert_arrows(self::convert_hydrate_dots($text));
        [$prepared, $scinotation] = self::extract_scientific_notation($prepared, $overrides);

        $output = '';
        $lastindex = 0;
        if (preg_match_all(self::CANDIDATE_PATTERN, $prepared, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $match) {
                [$span, $offset] = $match;
                $output .= self::escape_html(substr($prepared, $lastindex, $offset - $lastindex));
                if (array_key_exists($span, $overrides)) {
                    // Overrides win: keep their html away from the leftover-caret pass.
                    $key = "\x02ovr" . count($scinotation) . "\x02";
                    $scinotation[$key] = $overrides[$span];
                    $output .= $key;
                } else if (
                    preg_match(self::CHARGED_PARTICLE_PATTERN, $span, $particle)
                    && ['e' => '-', 'p' => '+', 'n' => '0'][$particle[2]] === $particle[3]
                ) {
                    // A bracket around it, e.g. "(p^+)", stays as literal text.
                    $output .= $particle[1] . $particle[2] . '<sup>' . $particle[3] . '</sup>' . $particle[4];
                } else if (
                    preg_match('/[A-Z]/', $span)
                    || preg_match('/^[(\[]*(?:\d+|\?)\/(?:[-+]?\d+|\?)[enp][)\]]*\?*$/', $span)
                ) {
                    // The uppercase check alone would miss subatomic-particle
                    // nuclear symbols (e.g. "0/-1e"), whose symbol is a bare
                    // lowercase letter - see {@see PARTICLE_SYMBOLS}. They may
                    // be wrapped in brackets, e.g. "(0/-1e)", or followed by
                    // a question mark.
                    $output .= self::process_candidate_span($span);
                } else {
                    $output .= self::escape_html($span);
                }
                $lastindex = $offset + strlen($span);
            }
        }
        $output .= self::escape_html(substr($prepared, $lastindex));

        return self::restore_scientific_notation(self::convert_leftover_marks($output), $scinotation);
    }

    /**
     * Parse the admin-configured overrides setting into a lookup array.
     *
     * One override per line, in the form "token = replacement html".
     * Blank lines and lines starting with "#" are ignored. The token is
     * matched exactly against a candidate span (the same maximal run of
     * formula-shaped characters the automatic detector considers), so an
     * override for "H2O" only matches the standalone text "H2O", not
     * "H2O" inside a longer word.
     *
     * @param string $raw the raw setting value.
     * @return array<string, string> token => replacement HTML.
     */
    public static function parse_overrides(string $raw): array {
        $overrides = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = explode('=', $line, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $token = trim($parts[0]);
            if ($token === '') {
                continue;
            }
            $overrides[$token] = trim($parts[1]);
        }
        return $overrides;
    }

    /**
     * Whether formatting actually changed anything, used by callers to
     * decide whether a DOM replacement is worthwhile. Compares against a
     * plain HTML-escape of the same input (no arrow conversion, no
     * chemistry, no overrides applied) rather than only checking for
     * <sub>/<sup>, since an override's replacement need not use either,
     * and a pure arrow conversion (e.g. "A -> B") has no sub/sup at all.
     *
     * @param string $text the original plain text that was formatted.
     * @param string $formatted the return value of {@see format()} for that text.
     * @return bool
     */
    public static function has_changes(string $text, string $formatted): bool {
        return $formatted !== self::escape_html($text);
    }

    /**
     * HTML-escape a plain text string.
     *
     * @param string $text
     * @return string
     */
    private static function escape_html(string $text): string {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Replace reaction arrow shorthand with proper arrow characters.
     *
     * @param string $text
     * @return string
     */
    private static function convert_arrows(string $text): string {
        return preg_replace_callback(
            self::ARROW_PATTERN,
            static fn($match) => ($match[0] === '<=>' || $match[0] === '<->') ? '⇌' : '→',
            $text
        );
    }

    /**
     * Turn the carets and underscores that no chemistry rule used into
     * superscripts and subscripts: "[A]^2", "M^-1 s^-1", "2^6", "R^+",
     * "[A]_0", "k_2". Runs on the scanned output, so every caret a formula,
     * ion or power of ten needed is already gone. The output only holds
     * tags this formatter made (none contain "^" or "_"), so the patterns
     * never touch markup.
     *
     * @param string $html
     * @return string
     */
    private static function convert_leftover_marks(string $html): string {
        if (!str_contains($html, '^') && !str_contains($html, '_')) {
            return $html;
        }
        // Question-variable placeholders such as "{T_K}" or "{=10^x}" (Formulas
        // and calculated questions) are left exactly as they are: their inside
        // is swapped for an inert marker while the patterns run, and nothing
        // may attach to the brace itself ("10^-{pH}" stays as typed).
        $placeholders = [];
        $html = preg_replace_callback('/\{[^{}]*\}/', static function (array $m) use (&$placeholders): string {
            $placeholders[] = $m[0];
            return "{\x03" . (count($placeholders) - 1) . "\x03}";
        }, $html) ?? $html;
        $html = preg_replace_callback(self::LEFTOVER_CARET_PATTERN, static function (array $m) use ($html): string {
            $before = substr($html, max(0, $m[0][1] - 12), min(12, $m[0][1]));
            // A lone particle letter with the wrong charge ("e^+", "n^+") is left
            // for the author to spot, and so is a version-like number ("2.10^3").
            // "2p^6" is a filled sublevel in an electron configuration, not a proton.
            $issublevel = preg_match('/(?<![A-Za-z0-9.])[2-7]p$/', $before) && preg_match('/^[1-6]$/', $m[1][0]);
            if (!$issublevel && preg_match('/(?<![A-Za-z])[enp]$|\d\.\d+$/', $before)) {
                return $m[0][0];
            }
            return '<sup>' . $m[1][0] . '</sup>';
        }, $html, -1, $count, PREG_OFFSET_CAPTURE) ?? $html;
        $html = preg_replace(self::BRACKET_SUBSCRIPT_PATTERN, '<sub>$1</sub>', $html) ?? $html;
        $html = preg_replace(self::SYMBOL_SUBSCRIPT_PATTERN, '$1<sub>$2</sub>', $html) ?? $html;
        $restore = static fn(array $m): string => $placeholders[(int)$m[1]];
        return preg_replace_callback('/\{\x03(\d+)\x03\}/', $restore, $html) ?? $html;
    }

    /**
     * Normalise a period used as a hydrate separator ("CuSO4.5H2O") into a
     * proper middle dot ("CuSO4·5H2O"). Any surrounding spaces are dropped so
     * the result is the canonical form. See {@see HYDRATE_DOT_PATTERN} for the
     * guards that keep ordinary periods untouched.
     *
     * @param string $text
     * @return string
     */
    private static function convert_hydrate_dots(string $text): string {
        return preg_replace_callback(
            self::HYDRATE_DOT_PATTERN,
            static function (array $match): string {
                [$whole, $salt, $separator, $water] = $match;
                // A full stop glued to the word and followed by a space ends
                // a sentence ("... is CO2. H2O is ..."), it isn't a hydrate dot.
                if (preg_match('/^\.\s+$/', $separator)) {
                    return $whole;
                }
                $body = ltrim($salt, '0123456789');
                if (!preg_match('/[A-Za-z)\]]\d{0,3}$/', $salt) || $body === '' || self::parse_formula_body($body) === null) {
                    return $whole;
                }
                return $salt . "\u{00B7}" . $water;
            },
            $text
        );
    }

    /**
     * Lift every scientific-notation region ("6.02E23", "6.02x10^23",
     * "10^23", ...), thermodynamic symbol ("ΔH°f") and equilibrium
     * constant ("Ka", "pKa") out of the text, returning the text with each one
     * replaced by an inert sentinel plus a map of sentinel => rendered
     * HTML.
     *
     * Unlike the arrow and hydrate-dot conversions, which substitute one
     * plain character for another, this one has to emit real <sup> markup.
     * If that markup were left in the string the candidate-span scanner in
     * {@see format()} would HTML-escape the angle brackets of the gaps
     * around it. Extracting the region and splicing it back in after the
     * scan (see {@see restore_scientific_notation}) keeps the scanner
     * working on plain text throughout.
     *
     * @param string $text text with arrows and hydrate dots already converted.
     * @param array<string, string> $overrides admin-configured exact-match
     *        overrides; a region whose literal text is an override key is
     *        left in place so {@see format()}'s scan can apply the override,
     *        keeping the "overrides win" contract.
     * @return array{0: string, 1: array<string, string>} the rewritten text
     *         and the sentinel => HTML map (empty if nothing matched).
     */
    private static function extract_scientific_notation(string $text, array $overrides): array {
        if (str_contains($text, "\x02")) {
            // The sentinel delimiter is already present in the content
            // (this should never happen with real editor input); splicing
            // back in afterwards would not be safe, so do nothing.
            return [$text, []];
        }

        $replacements = [];
        $store = static function (string $matched, string $html) use (&$replacements, $overrides): string {
            if (array_key_exists($matched, $overrides)) {
                // Leave it for the scan to override, exactly as for a formula.
                return $matched;
            }
            $key = sprintf(self::SCINOTATION_SENTINEL, count($replacements));
            $replacements[$key] = $html;
            return $key;
        };

        // Thermodynamic symbols and equilibrium constants carry a <sub>, so
        // they are lifted out the same way as scientific notation.
        $result = preg_replace_callback(
            self::THERMO_SYMBOL_PATTERN,
            static fn(array $m): string => ($m[2] !== '' && $m[4] !== '') ? $m[0] : $store(
                $m[0],
                "\u{0394}" . $m[1] . ($m[2] . $m[4] !== '' ? "\u{00B0}" : '') . '<sub>' . $m[3] . '</sub>'
            ),
            $text
        );
        if ($result !== null) {
            $text = $result;
        }
        $result = preg_replace_callback(
            self::EQUILIBRIUM_CONSTANT_PATTERN,
            static fn(array $m): string => $store($m[0], $m[1] . 'K<sub>' . $m[2] . $m[3] . '</sub>'),
            $text
        );
        if ($result !== null) {
            $text = $result;
        }

        $result = preg_replace_callback(
            self::KINETICS_SYMBOL_PATTERN,
            static fn(array $m): string => $store($m[0], ($m[1] !== '' ? 'E<sub>a' : 't<sub>1/2') . '</sub>'),
            $text
        );
        if ($result !== null) {
            $text = $result;
        }

        $mantissatimespower = static fn(array $m): string =>
            $store($m[0], $m[1] . ' ' . "\u{00D7}" . ' 10<sup>' . ltrim($m[2], '+') . '</sup>');

        foreach ([self::SCINOTATION_E_PATTERN, self::SCINOTATION_TIMES_PATTERN] as $pattern) {
            $result = preg_replace_callback($pattern, $mantissatimespower, $text);
            if ($result !== null) {
                $text = $result;
            }
        }

        // Bare "10^n" last, so it does not pre-empt the "x 10^n" tail of a
        // full "mantissa x 10^n" expression handled above.
        $result = preg_replace_callback(
            self::SCINOTATION_POWER_PATTERN,
            static fn(array $m): string => $store($m[0], '10<sup>' . ltrim($m[1], '+') . '</sup>'),
            $text
        );
        if ($result !== null) {
            $text = $result;
        }

        return [$text, $replacements];
    }

    /**
     * Swap the rendered scientific-notation HTML back in for the sentinels
     * that {@see extract_scientific_notation} left in the text.
     *
     * @param string $html the scanned output, still containing sentinels.
     * @param array<string, string> $replacements sentinel => HTML map.
     * @return string
     */
    private static function restore_scientific_notation(string $html, array $replacements): string {
        return $replacements === [] ? $html : strtr($html, $replacements);
    }

    /**
     * Attempt to match a single element symbol at the given position,
     * preferring the two-letter symbol (which must be Titlecase) over the
     * one-letter symbol, matching real chemical notation exactly.
     *
     * @param string $str
     * @param int $pos
     * @return ?string the matched symbol, or null if none matches here.
     */
    private static function match_element(string $str, int $pos): ?string {
        $two = substr($str, $pos, 2);
        if (preg_match('/^[A-Z][a-z]$/', $two) && in_array($two, self::ELEMENTS_2, true)) {
            return $two;
        }
        $one = $str[$pos] ?? '';
        if (preg_match('/^[A-Z]$/', $one) && in_array($one, self::ELEMENTS_1, true)) {
            return $one;
        }
        return null;
    }

    /**
     * Recursive-descent parse of a formula body: a sequence of elements
     * (each optionally followed by a digit run) and/or bracketed groups
     * (each optionally followed by a digit run). The whole of $str must
     * be consumed for the parse to be considered valid - partial matches
     * are rejected so that ambiguous text is left untouched.
     *
     * @param string $str the formula, with any trailing charge already removed.
     * @return ?array{segments: array, elementcount: int, hasdigit: bool, hasgroup: bool}
     */
    private static function parse_formula_body(string $str): ?array {
        $len = strlen($str);
        $state = new \stdClass();
        $state->pos = 0;
        $state->elementcount = 0;
        $state->hasdigit = false;
        $state->hasgroup = false;
        $state->segments = [];

        $consumedigits = function () use ($str, $len, $state): void {
            $start = $state->pos;
            while ($state->pos < $len && ctype_digit($str[$state->pos])) {
                $state->pos++;
            }
            if ($state->pos > $start) {
                $state->hasdigit = true;
                $state->segments[] = ['type' => 'sub', 'value' => substr($str, $start, $state->pos - $start)];
            }
        };

        $parseunits = function (?string $closing) use (&$parseunits, $str, $len, $state, $consumedigits): bool {
            $matchedany = false;
            while ($state->pos < $len && ($closing === null || $str[$state->pos] !== $closing)) {
                $ch = $str[$state->pos];
                if ($ch === '(' || $ch === '[') {
                    $close = $ch === '(' ? ')' : ']';
                    $state->segments[] = ['type' => 'text', 'value' => $ch];
                    $state->pos++;
                    $state->hasgroup = true;
                    if (!$parseunits($close) || $state->pos >= $len || $str[$state->pos] !== $close) {
                        return false;
                    }
                    $state->segments[] = ['type' => 'text', 'value' => $close];
                    $state->pos++;
                    $consumedigits();
                    $matchedany = true;
                    continue;
                }
                $element = self::match_element($str, $state->pos);
                if ($element === null) {
                    break;
                }
                $state->segments[] = ['type' => 'text', 'value' => $element];
                $state->pos += strlen($element);
                $state->elementcount++;
                $consumedigits();
                $matchedany = true;
            }
            return $matchedany;
        };

        if (!$parseunits(null) || $state->pos !== $len) {
            return null;
        }
        return [
            'segments' => $state->segments,
            'elementcount' => $state->elementcount,
            'hasdigit' => $state->hasdigit,
            'hasgroup' => $state->hasgroup,
        ];
    }

    /**
     * Check for isotope notation, e.g. "U-238" or "238-U", in either
     * order. The whole candidate span must match exactly.
     *
     * @param string $span
     * @return ?string the formatted isotope HTML, or null if not isotope notation.
     */
    private static function try_format_isotope(string $span): ?string {
        if (preg_match('/^([A-Z][a-z]?)-(\d+|\?)$/', $span, $match)) {
            if (self::is_plausible_mass_number($match[1], $match[2])) {
                return '<sup>' . $match[2] . '</sup>' . $match[1];
            }
        }
        if (preg_match('/^(\d+|\?)-([A-Z][a-z]?)$/', $span, $match)) {
            if (self::is_plausible_mass_number($match[2], $match[1])) {
                return '<sup>' . $match[1] . '</sup>' . $match[2];
            }
        }
        return null;
    }

    /**
     * Whether a mass number is physically possible for the given element:
     * the mass number (protons + neutrons) can never be less than the
     * element's atomic number (protons alone). Without this check, an
     * element symbol followed by a numeric ionic charge (e.g. "I-1", the
     * iodide ion with a -1 charge) is indistinguishable by shape alone
     * from isotope notation (e.g. "U-238") and would be wrongly claimed
     * as an impossible mass-number-1 isotope of iodine instead of being
     * left for the charge-parsing logic below to handle.
     *
     * @param string $symbol element symbol.
     * @param string $massnumber the candidate mass number, as digits.
     * @return bool
     */
    private static function is_plausible_mass_number(string $symbol, string $massnumber): bool {
        if ($symbol === self::UNKNOWN_ELEMENT_PLACEHOLDER) {
            // There is no atomic number to compare against for an unknown
            // element, so any mass number is accepted.
            return true;
        }
        if (!array_key_exists($symbol, self::ATOMIC_NUMBERS)) {
            return false;
        }
        if ($massnumber === '?') {
            // An unknown mass number can't be checked against the (known)
            // element's atomic number, so it is accepted unconditionally.
            return true;
        }
        return (int) $massnumber >= self::ATOMIC_NUMBERS[$symbol];
    }

    /**
     * Check for full nuclear symbol notation, e.g. "238/92U": mass number
     * (superscript) then atomic number (subscript), both to the left of
     * the element symbol. Also covers subatomic particles, whose atomic
     * number may be negative (e.g. "0/-1e", the beta particle) and whose
     * symbol is a bare lowercase letter (see {@see self::PARTICLE_SYMBOLS}).
     * An element (not a particle) may carry a charge after the symbol, e.g.
     * "37/17Cl-" or "56/26Fe3+" (the caret has already been stripped from
     * "37/17Cl^-"); it is rendered as a superscript, as on a plain ion.
     * The whole candidate span must match exactly.
     *
     * @param string $span
     * @return ?string the formatted HTML, or null if not this notation.
     */
    private static function try_format_nuclear_symbol(string $span): ?string {
        if (preg_match(self::NUCLEAR_SYMBOL_PATTERN, $span, $match)) {
            $symbol = ($match[3] ?? '') !== '' ? $match[3] : $match[5];
            $charge = $match[4] ?? '';
            if ($charge !== '' && ctype_digit($match[1]) && ctype_digit($match[2]) && (int) $match[1] < (int) $match[2]) {
                // No real nuclide has fewer nucleons than protons, so this is
                // a fraction before an ion, e.g. "1/2H+", not a charged nuclide.
                return null;
            }
            $issymbol = $symbol === self::UNKNOWN_ELEMENT_PLACEHOLDER
                || in_array($symbol, self::ELEMENTS_1, true)
                || in_array($symbol, self::ELEMENTS_2, true)
                || in_array($symbol, self::PARTICLE_SYMBOLS, true);
            if ($issymbol) {
                // A sign-first charge ("+2") is shown magnitude-first ("2+"),
                // as on any other ion.
                if (preg_match('/^([+\-])(\d+)$/', $charge, $signfirst)) {
                    $charge = $signfirst[2] . $signfirst[1];
                }
                // The mass number and atomic number are wrapped together so
                // filter_chemformula's styles.css can stack them vertically
                // (one above the other) rather than the sequential
                // left-to-right placement plain <sup>/<sub> would give.
                return '<span class="filter-chemformula-nuclide"><sup>' . $match[1] . '</sup>' .
                    '<sub>' . $match[2] . '</sub></span>' . $symbol .
                    ($charge !== '' ? '<sup>' . $charge . '</sup>' : '');
            }
        }
        return null;
    }

    /**
     * Render a successfully-parsed formula body plus its optional
     * trailing charge back out to HTML.
     *
     * @param array $parsed
     * @param string $charge
     * @return string
     */
    private static function render_formula(array $parsed, string $charge): string {
        $html = '';
        foreach ($parsed['segments'] as $segment) {
            $html .= $segment['type'] === 'sub' ? '<sub>' . $segment['value'] . '</sub>' : $segment['value'];
        }
        if ($charge !== '') {
            $html .= '<sup>' . $charge . '</sup>';
        }
        return $html;
    }

    /**
     * Try to fully validate and format a single candidate span as
     * chemistry. If it does not resolve completely and unambiguously,
     * the original text is returned unchanged (HTML-escaped).
     *
     * This is a thin wrapper around {@see process_candidate_span_inner}
     * that adds one fallback: a span wrapped in a matching outer bracket
     * pair with nothing following the closing bracket - e.g. "(SO4^2-)",
     * used to parenthesise an entire ion/charge notation in prose - where
     * the direct attempt found nothing to format. In that case the
     * brackets almost certainly aren't a formula group (a real group like
     * "Ca(OH)2" is followed by a subscript and {@see process_candidate_span_inner}
     * already parses it directly), so the interior is retried on its own
     * and, if that resolves, the brackets are kept as plain literal text
     * around it - matching how the same text renders when written with
     * spaces, e.g. "( SO4^2- )", which splits into separate candidate spans.
     *
     * A second fallback handles a bracket that belongs to the surrounding
     * prose rather than the formula - e.g. the "(" in "glucose (C6H12O6,
     * molar mass ...)", where the comma ends the span before the matching
     * ")" arrives. If the span's brackets don't balance and the excess
     * bracket sits at its leading (or trailing) edge, that bracket is kept
     * as literal text and the remainder retried.
     *
     * @param string $rawspan
     * @return string
     */
    private static function process_candidate_span(string $rawspan): string {
        $direct = self::process_candidate_span_inner($rawspan);
        if (self::has_changes($rawspan, $direct)) {
            return $direct;
        }

        if (strlen($rawspan) >= 2) {
            $openchar = $rawspan[0];
            $closechar = $rawspan[strlen($rawspan) - 1];
            $matchingclose = $openchar === '(' ? ')' : ($openchar === '[' ? ']' : null);
            if ($matchingclose !== null && $closechar === $matchingclose) {
                $inner = substr($rawspan, 1, -1);
                if ($inner !== '' && self::brackets_balance($inner)) {
                    $formattedinner = self::process_candidate_span_inner($inner);
                    if (self::has_changes($inner, $formattedinner)) {
                        return self::escape_html($openchar) . $formattedinner . self::escape_html($closechar);
                    }
                }
            }

            $opens = substr_count($rawspan, '(') + substr_count($rawspan, '[');
            $closes = substr_count($rawspan, ')') + substr_count($rawspan, ']');
            if ($opens > $closes && ($openchar === '(' || $openchar === '[')) {
                $rest = substr($rawspan, 1);
                $formattedrest = self::process_candidate_span($rest);
                if (self::has_changes($rest, $formattedrest)) {
                    return self::escape_html($openchar) . $formattedrest;
                }
            } else if ($closes > $opens && ($closechar === ')' || $closechar === ']')) {
                $rest = substr($rawspan, 0, -1);
                $formattedrest = self::process_candidate_span($rest);
                if (self::has_changes($rest, $formattedrest)) {
                    return $formattedrest . self::escape_html($closechar);
                }
            }
        }

        $pieces = self::split_glued_pieces($rawspan);
        if (count($pieces) > 1) {
            $output = '';
            foreach ($pieces as $piece) {
                $output .= preg_match('/[A-Z]/', $piece) ? self::process_candidate_span($piece) : self::escape_html($piece);
            }
            if (self::has_changes($rawspan, $output)) {
                return $output;
            }
        }

        return $direct;
    }

    /**
     * Split a span into pieces that can each be a formula, for formulas
     * glued to other characters: square-bracket concentrations
     * ("-log[H3O^+]", "[H3O^+][OH^-]", "log([A^-]/[HA])"), formulas either
     * side of a slash ("HOCl/OCl^-") and a lowercase prefix before a
     * bracket ("n(CH3COOH)"). Each piece is then formatted on its own. A
     * span that is a single piece comes back unchanged.
     *
     * @param string $span
     * @return string[] the pieces, in order, without empty ones.
     */
    private static function split_glued_pieces(string $span): array {
        return preg_split(self::GLUED_SEPARATOR_PATTERN, $span, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [$span];
    }

    /**
     * Whether every bracket in a string closes in order, e.g. "NH3(aq)"
     * but not "a)(b".
     *
     * @param string $text
     * @return bool
     */
    private static function brackets_balance(string $text): bool {
        $stack = [];
        foreach (str_split($text) as $char) {
            if ($char === '(' || $char === '[') {
                $stack[] = $char === '(' ? ')' : ']';
            } else if ($char === ')' || $char === ']') {
                if (array_pop($stack) !== $char) {
                    return false;
                }
            }
        }
        return $stack === [];
    }

    /**
     * The actual candidate-span resolution logic; see {@see process_candidate_span},
     * which wraps this with an outer-bracket fallback.
     *
     * @param string $rawspan
     * @return string
     */
    private static function process_candidate_span_inner(string $rawspan): string {
        if ($rawspan === '') {
            return self::escape_html($rawspan);
        }

        // The caret is only ever a visual hint before a charge, e.g. "SO4^2-",
        // so it is safe to strip for the leading-digit, isotope and
        // nuclear-symbol checks.
        $bareforisotopecheck = str_replace('^', '', $rawspan);
        $isnumberfirstisotope = (bool) preg_match('/^(?:\d+|\?)-[A-Z][a-z]?$/', $bareforisotopecheck);
        $iselementfirstisotope = (bool) preg_match('/^[A-Z][a-z]?-(?:\d+|\?)$/', $bareforisotopecheck);
        $isnuclearsymbol = (bool) preg_match(self::NUCLEAR_SYMBOL_PATTERN, $bareforisotopecheck);
        $isrecognisedplaceholdershape = $isnumberfirstisotope || $iselementfirstisotope || $isnuclearsymbol;

        // A "?" is only meaningful as the unknown-number placeholder inside
        // isotope/nuclear-symbol notation (e.g. "?-235", "235/?U"). Anywhere
        // else it is just punctuation that happens to be glued onto a
        // formula with no space (e.g. "What is H2O?") - such edge "?"
        // characters are peeled off and re-processed separately, the same
        // way a leading stoichiometric coefficient is, so they never block
        // recognition of the chemistry underneath. This runs before the
        // coefficient check, so "118/50Sn?" is not split into "118" + "/50Sn?".
        if (!$isrecognisedplaceholdershape && (str_starts_with($rawspan, '?') || str_ends_with($rawspan, '?'))) {
            $core = trim($rawspan, '?');
            if ($core === '') {
                return self::escape_html($rawspan);
            }
            $leading = str_repeat('?', strlen($rawspan) - strlen(ltrim($rawspan, '?')));
            $trailing = str_repeat('?', strlen($rawspan) - strlen(rtrim($rawspan, '?')));
            return self::escape_html($leading) . self::process_candidate_span($core) . self::escape_html($trailing);
        }

        // A leading run of digits that is not itself isotope notation or a
        // nuclear symbol's mass number - or a variable "x", as in the
        // hydrate "Na2CO3·xH2O" - is a stoichiometric coefficient and
        // must never be treated as part of the formula token - it is left
        // untouched and the remainder re-processed.
        if (!$isrecognisedplaceholdershape && preg_match('/^(?:\d+|x(?=[A-Z]))/', $rawspan, $coefficientmatch)) {
            $coefficient = $coefficientmatch[0];
            $rest = substr($rawspan, strlen($coefficient));
            if ($rest === '') {
                return self::escape_html($rawspan);
            }
            return self::escape_html($coefficient) . self::process_candidate_span($rest);
        }

        $nuclearsymbol = self::try_format_nuclear_symbol($bareforisotopecheck);
        if ($nuclearsymbol !== null) {
            return $nuclearsymbol;
        }

        $isotope = self::try_format_isotope($bareforisotopecheck);
        if ($isotope !== null) {
            return $isotope;
        }

        // From here on, a caret (if present) only ever marks the charge boundary.
        $working = $rawspan;
        $workingbare = str_replace('^', '', $working);
        $statelabel = '';
        foreach (self::STATE_LABELS as $label) {
            if (strlen($workingbare) > strlen($label) && str_ends_with($workingbare, $label)) {
                $statelabel = $label;
                $working = substr($working, 0, strlen($working) - strlen($label));
                break;
            }
        }

        $base = $working;
        $charge = '';
        $caretindex = strpos($working, '^');
        if ($caretindex !== false) {
            // A caret unambiguously separates the base formula from its
            // charge, resolving cases a plain digit run can't (e.g.
            // "SO4^2-": without the caret, the subscript "4" and charge
            // "2" would merge into one indistinguishable digit run).
            $beforecaret = substr($working, 0, $caretindex);
            $aftercaret = substr($working, $caretindex + 1);
            if (preg_match('/^(?:\d+[+\-]|[+\-]\d*)$/', $aftercaret)) {
                $base = $beforecaret;
                $charge = $aftercaret;
            } else {
                return self::escape_html($rawspan);
            }
        } else {
            // Charges may be written magnitude-then-sign ("2+") or
            // sign-then-magnitude ("+2"); both are accepted here.
            if (
                preg_match('/^([\s\S]*?)(\d+[+\-]|[+\-]\d*)$/', $working, $chargematch)
                && strlen($chargematch[1]) > 0
            ) {
                $base = $chargematch[1];
                $charge = $chargematch[2];
                [$base, $charge] = self::split_caretless_polyatomic_charge($base, $charge);
            }
        }

        // Normalise a sign-first charge ("+2") to the conventional
        // magnitude-then-sign form ("2+") used in real chemical notation,
        // so the rendered output always looks the same regardless of
        // which order the author typed it in.
        if (preg_match('/^([+\-])(\d+)$/', $charge, $signfirst)) {
            $charge = $signfirst[2] . $signfirst[1];
        }

        $parsed = self::parse_formula_body($base);
        if ($parsed === null) {
            return self::escape_html($rawspan);
        }

        $isunambiguouschemistry = $parsed['elementcount'] >= 2 || $parsed['hasdigit'] || $parsed['hasgroup'] || $charge !== '';
        if (!$isunambiguouschemistry) {
            return self::escape_html($rawspan);
        }

        return self::render_formula($parsed, $charge) . self::escape_html($statelabel);
    }

    /**
     * Re-split a caretless "digits+sign" charge on a polyatomic ion, where
     * the subscript and the charge magnitude run together (e.g. "SO42-").
     *
     * The initial split gives every trailing digit to the charge, which is
     * right for a single element ("Mg2+", "Fe3+") but wrong for "SO42-",
     * "NO3-" or "NH4+". For a base with 2+ element symbols (or a group),
     * ending in something that can carry a subscript, read the digits the
     * way they are almost always meant: one digit other than 1 is the
     * subscript and the charge is 1 ("NO3-" -> NO3 + "-"); with two or
     * more the last digit is the charge ("SO42-" -> SO4 + "2-"). A lone
     * "1" stays the charge ("H3O1+"), since a subscript 1 is never
     * written. A "]" ending is left alone, since a charge follows a
     * complex-ion bracket directly ("[Cu(NH3)4]2+"). The caret form is
     * always unambiguous and never reaches here.
     *
     * @param string $base the formula before the charge.
     * @param string $charge the charge as first split off.
     * @return array{0:string, 1:string} the (possibly re-split) base and charge.
     */
    private static function split_caretless_polyatomic_charge(string $base, string $charge): array {
        if (!preg_match('/^(\d+)([+\-])$/', $charge, $m) || $m[1] === '1' || !preg_match('/[A-Za-z)]$/', $base)) {
            return [$base, $charge];
        }
        $parsed = self::parse_formula_body($base);
        if ($parsed === null || ($parsed['elementcount'] < 2 && !$parsed['hasgroup'])) {
            return [$base, $charge];
        }
        $digits = $m[1];
        $magnitude = strlen($digits) >= 2 ? substr($digits, -1) : '';
        return [$base . substr($digits, 0, strlen($digits) - strlen($magnitude)), $magnitude . $m[2]];
    }
}
