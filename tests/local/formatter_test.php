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
 * Unit tests for the pure filter_chemformula formatter.
 *
 * Mirrors the case set that used to live in tiny_chemformula's jest
 * suite (tests/jest/formatter.test.js), since this class is a direct
 * PHP port of that plugin's amd/src/formatter.js.
 *
 * @package    filter_chemformula
 * @category   test
 * @copyright  2026 Moodle
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \filter_chemformula\local\formatter
 */
final class formatter_test extends \basic_testcase {
    public function test_simple_formulas(): void {
        $this->assertSame('H<sub>2</sub>O', formatter::format('H2O'));
        $this->assertSame('CO<sub>2</sub>', formatter::format('CO2'));
        $this->assertSame('O<sub>2</sub>', formatter::format('O2'));
        $this->assertSame('2H<sub>2</sub>O', formatter::format('2H2O'));
        $this->assertSame('12H<sub>2</sub>O', formatter::format('12H2O'));
    }

    public function test_complex_formulas_with_groups(): void {
        $this->assertSame('Fe<sub>2</sub>(SO<sub>4</sub>)<sub>3</sub>', formatter::format('Fe2(SO4)3'));
        $this->assertSame('Mg(OH)<sub>2</sub>', formatter::format('Mg(OH)2'));
        $this->assertSame('K<sub>4</sub>[Fe(CN)<sub>6</sub>]', formatter::format('K4[Fe(CN)6]'));
    }

    public function test_ionic_charges(): void {
        $this->assertSame('Ca<sup>2+</sup>', formatter::format('Ca2+'));
        $this->assertSame('Na<sup>+</sup>', formatter::format('Na+'));
        $this->assertSame('Cl<sup>-</sup>', formatter::format('Cl-'));
        $this->assertSame('SO<sub>4</sub><sup>2-</sup>', formatter::format('SO4^2-'));
        $this->assertStringNotContainsString('^', formatter::format('SO4^2-'));
    }

    public function test_sign_first_charges_are_recognised_and_normalised(): void {
        // Charges may be written magnitude-then-sign ("2+") or
        // sign-then-magnitude ("+2"); both must be recognised, and both
        // must render in the conventional magnitude-then-sign order.
        $this->assertSame('Mg<sup>2+</sup>', formatter::format('Mg+2'));
        $this->assertSame('Mg<sup>2+</sup>', formatter::format('Mg2+'));
        $this->assertSame('Cl<sup>+</sup>', formatter::format('Cl+'));
        $this->assertSame('H<sub>3</sub>O<sup>1+</sup>', formatter::format('H3O+1'));
        $this->assertSame('H<sub>3</sub>O<sup>1+</sup>', formatter::format('H3O1+'));
        $this->assertSame('SO<sub>4</sub><sup>2+</sup>', formatter::format('SO4^+2'));
        $this->assertSame('SO<sub>4</sub><sup>2+</sup>', formatter::format('SO4^2+'));
    }

    public function test_parenthesised_ion_notation(): void {
        // An entire ion (formula + charge) wrapped in its own outer
        // "(...)"/"[...]" - e.g. to parenthesise it in prose - is one
        // candidate span including the brackets, since "(" and ")" are
        // themselves candidate characters. Unlike a formula group such as
        // "Ca(OH)2" (followed by a subscript), nothing follows the closing
        // bracket here, so the brackets are kept as plain literal text and
        // the ion inside is still formatted, matching how the same text
        // renders when written with spaces around the brackets.
        $this->assertSame('(SO<sub>4</sub><sup>2-</sup>)', formatter::format('(SO4^2-)'));
        $this->assertSame('( SO<sub>4</sub><sup>2-</sup> )', formatter::format('( SO4^2- )'));
        $this->assertSame('(NO<sub>3</sub><sup>-</sup>)', formatter::format('(NO3^-)'));
        $this->assertSame('(PO<sub>4</sub><sup>3-</sup>)', formatter::format('(PO4^3-)'));
        $this->assertSame('(NH<sub>4</sub><sup>+</sup>)', formatter::format('(NH4^+)'));
        $this->assertSame('(CO<sub>3</sub><sup>2-</sup>)', formatter::format('(CO3^2-)'));
        $this->assertSame('[Cr<sub>2</sub>O<sub>7</sub><sup>2-</sup>]', formatter::format('[Cr2O7^2-]'));

        // A genuine formula group followed by a subscript is unaffected -
        // it is still parsed directly as part of the formula body.
        $this->assertSame('Ca(OH)<sub>2</sub>', formatter::format('Ca(OH)2'));

        // A standalone group with nothing to format inside (no digits, no
        // charge) still renders as plain literal text either way.
        $this->assertSame('(OH)', formatter::format('(OH)'));
    }

    public function test_backtick_literal_is_left_as_typed(): void {
        $this->assertSame('Model PS5 and H<sub>2</sub>O', formatter::format('Model `PS5` and H2O'));
        $this->assertSame(
            '6.02x10^23 vs 6.02 × 10<sup>23</sup>',
            formatter::format('`6.02x10^23` vs 6.02x10^23')
        );
        $this->assertSame('U-238 vs <sup>238</sup>U', formatter::format('`U-238` vs U-238'));
        $this->assertSame('a -&gt; b', formatter::format('`a -> b`'));

        // Overrides don't apply inside a literal either.
        $this->assertSame('N95', formatter::format('`N95`', ['N95' => '<b>N95</b>']));

        // No conversion can straddle the literal's edge.
        $this->assertSame('CuSO4.5H<sub>2</sub>O', formatter::format('`CuSO4`.5H2O'));

        // Unpaired, empty or multi-line backticks are ordinary text.
        $this->assertSame('one ` tick H<sub>2</sub>O', formatter::format('one ` tick H2O'));
        $this->assertSame('`` H<sub>2</sub>O', formatter::format('`` H2O'));
        $this->assertSame("`H<sub>2</sub>O\nCO<sub>2</sub>`", formatter::format("`H2O\nCO2`"));
    }

    public function test_formula_next_to_an_unbalanced_prose_bracket(): void {
        // A comma (or any non-candidate character) ends the span before the
        // prose bracket's partner arrives, so the span carries a lone
        // leading "(" or trailing ")" - kept as literal text around the
        // formula.
        $this->assertSame(
            'glucose (C<sub>6</sub>H<sub>12</sub>O<sub>6</sub>, molar mass = 180.16 g/mol).',
            formatter::format('glucose (C6H12O6, molar mass = 180.16 g/mol).')
        );
        $this->assertSame('(Mg(OH)<sub>2</sub>, a base)', formatter::format('(Mg(OH)2, a base)'));
        $this->assertSame('[SO<sub>4</sub><sup>2-</sup>; x]', formatter::format('[SO4^2-; x]'));
        $this->assertSame('(glucose, C<sub>6</sub>H<sub>12</sub>O<sub>6</sub>)', formatter::format('(glucose, C6H12O6)'));
        $this->assertSame('((H<sub>2</sub>O, x', formatter::format('((H2O, x'));

        // Nothing chemical underneath: the span is left as-is.
        $this->assertSame('(OH, x)', formatter::format('(OH, x)'));
        $this->assertSame('Ca(OH', formatter::format('Ca(OH'));
    }

    public function test_isotopes(): void {
        $this->assertSame('<sup>238</sup>U', formatter::format('U-238'));
        $this->assertSame('<sup>238</sup>U', formatter::format('238-U'));
        $this->assertSame('<sup>14</sup>C', formatter::format('C-14'));
    }

    public function test_element_digit_charges_are_not_mistaken_for_isotopes(): void {
        // Token "I-1" has the same "Element-digits" shape as isotope notation
        // like "U-238", but a mass number of 1 is physically impossible
        // for iodine (atomic number 53), so this must be recognised as
        // the iodide ion with a -1 charge, not a bogus isotope.
        $this->assertSame('I<sup>1-</sup>', formatter::format('I-1'));
    }

    public function test_full_nuclear_symbol_notation(): void {
        // Mass number (superscript) then atomic number (subscript), both
        // to the left of the element symbol, e.g. "238/92U". Both numbers
        // are wrapped in a span that styles.css stacks vertically.
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>238</sup><sub>92</sub></span>U',
            formatter::format('238/92U')
        );
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>14</sup><sub>6</sub></span>C',
            formatter::format('14/6C')
        );
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>1</sup><sub>1</sub></span>H',
            formatter::format('1/1H')
        );
    }

    public function test_nuclear_symbol_particles(): void {
        // Subatomic particles in nuclear-equation notation: the atomic
        // number may be negative (beta particle) and the symbol is a bare
        // lowercase letter rather than a capitalised element symbol.
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>0</sup><sub>-1</sub></span>e',
            formatter::format('0/-1e')
        );
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>0</sup><sub>1</sub></span>e',
            formatter::format('0/1e')
        );
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>1</sup><sub>0</sub></span>n',
            formatter::format('1/0n')
        );
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>1</sup><sub>1</sub></span>p',
            formatter::format('1/1p')
        );
    }

    public function test_bracketed_particle_nuclear_symbols(): void {
        // Particle symbols are lowercase, so they need their own route past
        // the uppercase check - including when wrapped in brackets.
        $this->assertSame(
            'a beta particle (<span class="filter-chemformula-nuclide"><sup>0</sup><sub>-1</sub></span>e).',
            formatter::format('a beta particle (0/-1e).')
        );
        $this->assertSame(
            '[<span class="filter-chemformula-nuclide"><sup>1</sup><sub>0</sub></span>n]',
            formatter::format('[1/0n]')
        );
    }

    public function test_question_mark_after_nuclear_symbol(): void {
        // The mass number must not be mistaken for a coefficient when a
        // question mark is glued onto the symbol.
        $this->assertSame(
            'atom of <span class="filter-chemformula-nuclide"><sup>118</sup><sub>50</sub></span>Sn?',
            formatter::format('atom of 118/50Sn?')
        );
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>0</sup><sub>-1</sub></span>e?',
            formatter::format('0/-1e?')
        );
    }

    public function test_nuclear_symbol_does_not_break_ordinary_slashes(): void {
        $this->assertSame('10/25/2024', formatter::format('10/25/2024'));
        $this->assertSame('and/or', formatter::format('and/or'));
    }

    /**
     * Nuclear symbols followed by a charge, with or without a caret.
     *
     * @return array
     */
    public static function charged_nuclear_symbol_provider(): array {
        $cl = '<span class="filter-chemformula-nuclide"><sup>37</sup><sub>17</sub></span>Cl';
        $fe = '<span class="filter-chemformula-nuclide"><sup>56</sup><sub>26</sub></span>Fe';
        $s = '<span class="filter-chemformula-nuclide"><sup>32</sup><sub>16</sub></span>S';
        $open = '<span class="filter-chemformula-nuclide">';
        return [
            'single minus' => ['37/17Cl-', $cl . '<sup>-</sup>'],
            'single minus, caret' => ['37/17Cl^-', $cl . '<sup>-</sup>'],
            'digit charge' => ['56/26Fe3+', $fe . '<sup>3+</sup>'],
            'digit charge, caret' => ['56/26Fe^3+', $fe . '<sup>3+</sup>'],
            'sign-first charge' => ['56/26Fe+3', $fe . '<sup>3+</sup>'],
            'two minus' => ['32/16S2-', $s . '<sup>2-</sup>'],
            'two minus, caret' => ['32/16S^2-', $s . '<sup>2-</sup>'],
            'unknown mass' => ['?/17Cl-', $open . '<sup>?</sup><sub>17</sub></span>Cl<sup>-</sup>'],
            'unknown atomic number' => ['37/?Cl^-', $open . '<sup>37</sup><sub>?</sub></span>Cl<sup>-</sup>'],
            'unknown element' => ['?/?X3+', $open . '<sup>?</sup><sub>?</sub></span>X<sup>3+</sup>'],
            'in brackets' => ['(37/17Cl-)', '(' . $cl . '<sup>-</sup>)'],
            'question mark' => ['37/17Cl-?', $cl . '<sup>-</sup>?'],
            'in a sentence' => ['For example, 37/17Cl- is a chlorine particle; 56/26Fe3+ too.',
                'For example, ' . $cl . '<sup>-</sup> is a chlorine particle; ' . $fe . '<sup>3+</sup> too.'],
        ];
    }

    /**
     * A nuclear symbol with a charge renders as the stacked nuclide plus a superscript charge.
     *
     * @param string $text
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('charged_nuclear_symbol_provider')]
    public function test_charged_nuclear_symbols(string $text, string $expected): void {
        $this->assertSame($expected, formatter::format($text));
    }

    public function test_charged_nuclear_symbol_neighbours_are_unchanged(): void {
        // Particle symbols, fractions, hyphen isotopes and slash pairs.
        $this->assertSame('<span class="filter-chemformula-nuclide"><sup>0</sup><sub>-1</sub></span>e', formatter::format('0/-1e'));
        $this->assertSame('<span class="filter-chemformula-nuclide"><sup>0</sup><sub>+1</sub></span>e', formatter::format('0/+1e'));
        $this->assertSame('<span class="filter-chemformula-nuclide"><sup>1</sup><sub>0</sub></span>n', formatter::format('1/0n'));
        $this->assertSame('<span class="filter-chemformula-nuclide"><sup>4</sup><sub>2</sub></span>He', formatter::format('4/2He'));
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>238</sup><sub>92</sub></span>U',
            formatter::format('238/92U')
        );
        // A particle never takes a charge in this notation.
        $this->assertSame('0/-1e-', formatter::format('0/-1e-'));
        $this->assertSame('1/2 and 3/4 cup', formatter::format('1/2 and 3/4 cup'));
        $this->assertSame('t<sub>1/2</sub>', formatter::format('t1/2'));
        $this->assertSame('<sup>238</sup>U <sup>238</sup>U <sup>37</sup>Cl', formatter::format('U-238 238-U Cl-37'));
        $this->assertSame('HOCl/OCl<sup>-</sup>', formatter::format('HOCl/OCl^-'));
        $this->assertSame('NH<sub>4</sub><sup>+</sup>/NH<sub>3</sub>', formatter::format('NH4+/NH3'));
        // Fewer nucleons than protons: a fraction before an ion, not a nuclide.
        $this->assertSame('1/2H<sup>+</sup>', formatter::format('1/2H+'));
        $this->assertSame('3/4Cl<sup>-</sup>', formatter::format('3/4Cl-'));
    }

    public function test_charged_particles(): void {
        $this->assertSame('Cu<sup>2+</sup> + 2 e<sup>-</sup> → Cu', formatter::format('Cu^2+ + 2 e^- → Cu'));
        $this->assertSame('p<sup>+</sup>, n<sup>0</sup>', formatter::format('p^+, n^0'));
        $this->assertSame('(2 mol e<sup>-</sup> / 1 mol Cu)', formatter::format('(2 mol e^- / 1 mol Cu)'));
        // Wrong charges, no caret and longer words stay as typed.
        $this->assertSame('e^+ n^+ p^- e-mail e^-x', formatter::format('e^+ n^+ p^- e-mail e^-x'));
    }

    public function test_thermodynamic_symbols(): void {
        $this->assertSame('ΔH°<sub>f</sub>', formatter::format('ΔH°f'));
        $this->assertSame('ΔG°<sub>rxn</sub> = -RT ln K', formatter::format('ΔG°rxn = -RT ln K'));
        $this->assertSame('ΔH<sub>vap</sub> and ΔH<sub>fus</sub>', formatter::format('ΔHvap and ΔHfus'));
        $this->assertSame('ΔS°<sub>surr</sub> + ΔS°<sub>sys</sub>', formatter::format('ΔS°surr + ΔS°sys'));
        $this->assertSame('ΔH°<sub>f</sub>(products)', formatter::format('ΔH°f(products)'));
        // The degree sign after the label moves before it; the increment sign becomes a Greek delta.
        $this->assertSame('ΔH°<sub>f</sub>', formatter::format("\u{2206}Hf°"));
        // No label, an unknown label, or two degree signs: left as typed.
        $this->assertSame('ΔT, ΔH, ΔEN, ΔH°for, ΔH°f°', formatter::format('ΔT, ΔH, ΔEN, ΔH°for, ΔH°f°'));
    }

    public function test_equilibrium_constants(): void {
        $this->assertSame('K<sub>a</sub>, K<sub>b</sub>, K<sub>w</sub>', formatter::format('Ka, Kb, Kw'));
        $this->assertSame('K<sub>sp</sub> of AgCl', formatter::format('Ksp of AgCl'));
        $this->assertSame('pK<sub>a</sub> = 4.74', formatter::format('pKa = 4.74'));
        $this->assertSame('K<sub>a1</sub> &gt; K<sub>a2</sub>', formatter::format('Ka1 > Ka2'));
        $this->assertSame('K<sub>b</sub>(NH<sub>3</sub>)', formatter::format('Kb(NH3)'));
        $this->assertSame('K<sub>c</sub>, K<sub>p</sub>, K<sub>eq</sub>', formatter::format('Kc, Kp, Keq'));
        // Potassium compounds and longer words are not constants.
        $this->assertSame('KF, KCl, Kilo, AKa, Kab', formatter::format('KF, KCl, Kilo, AKa, Kab'));
    }

    public function test_unknown_element_placeholder(): void {
        // Placeholder "X" stands in for an unknown element in "identify element X"
        // problems, e.g. given a mass number and atomic number, or given
        // an isotope notation. It is not a real element symbol, so it is
        // only recognised in these two notations, never in ordinary
        // formulas.
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>235</sup><sub>92</sub></span>X',
            formatter::format('235/92X')
        );
        $this->assertSame('<sup>235</sup>X', formatter::format('X-235'));
        $this->assertSame('<sup>235</sup>X', formatter::format('235-X'));
    }

    public function test_unknown_number_placeholder(): void {
        // Placeholder "?" stands in for an unknown mass number and/or atomic number in
        // isotope and nuclear symbol notation, e.g. given an element,
        // identify its unknown mass number. Either or both numbers may be
        // "?", and it works together with the "X" unknown-element
        // placeholder too.
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>?</sup><sub>92</sub></span>U',
            formatter::format('?/92U')
        );
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>235</sup><sub>?</sub></span>U',
            formatter::format('235/?U')
        );
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>?</sup><sub>?</sub></span>U',
            formatter::format('?/?U')
        );
        $this->assertSame(
            '<span class="filter-chemformula-nuclide"><sup>?</sup><sub>?</sub></span>X',
            formatter::format('?/?X')
        );
        $this->assertSame('<sup>?</sup>U', formatter::format('U-?'));
        $this->assertSame('<sup>?</sup>U', formatter::format('?-U'));
    }

    public function test_stray_question_mark_does_not_block_formula_detection(): void {
        // A "?" that is not part of isotope/nuclear-symbol notation is
        // ordinary punctuation that happens to be glued onto a formula
        // with no space (e.g. ending a sentence) - it must not prevent the
        // formula underneath from being recognised.
        $this->assertSame('H<sub>2</sub>O?', formatter::format('H2O?'));
        $this->assertSame(
            'What is H<sub>2</sub>O? A common substance.',
            formatter::format('What is H2O? A common substance.')
        );
        $this->assertSame('2H<sub>2</sub>O?', formatter::format('2H2O?'));
        $this->assertSame('<sup>238</sup>U?', formatter::format('U-238?'));
    }

    public function test_state_labels(): void {
        $this->assertSame('NaCl(aq)', formatter::format('NaCl(aq)'));
        $this->assertSame('H<sub>2</sub>O(l)', formatter::format('H2O(l)'));
        $this->assertSame('CO<sub>2</sub>(g)', formatter::format('CO2(g)'));
        $this->assertSame('NaCl(s)', formatter::format('NaCl(s)'));
        $this->assertSame('Fe<sub>2</sub>(SO<sub>4</sub>)<sub>3</sub>(aq)', formatter::format('Fe2(SO4)3(aq)'));
    }

    public function test_hydrate_dot_notation(): void {
        // A "." used as the hydrate separator becomes a proper middle dot, and
        // both the salt and the water are formatted.
        $this->assertSame('CuSO<sub>4</sub>·5H<sub>2</sub>O', formatter::format('CuSO4.5H2O'));
        $this->assertSame('MgSO<sub>4</sub>·7H<sub>2</sub>O', formatter::format('MgSO4.7H2O'));
        $this->assertSame('Na<sub>2</sub>CO<sub>3</sub>·10H<sub>2</sub>O', formatter::format('Na2CO3.10H2O'));
        $this->assertSame('Fe(NO<sub>3</sub>)<sub>3</sub>·9H<sub>2</sub>O', formatter::format('Fe(NO3)3.9H2O'));
        $this->assertSame('KAl(SO<sub>4</sub>)<sub>2</sub>·12H<sub>2</sub>O', formatter::format('KAl(SO4)2.12H2O'));

        // Monohydrate (no coefficient) and a trailing state label still work.
        $this->assertSame('CuSO<sub>4</sub>·H<sub>2</sub>O', formatter::format('CuSO4.H2O'));
        $this->assertSame('CoCl<sub>2</sub>·6H<sub>2</sub>O(s)', formatter::format('CoCl2.6H2O(s)'));

        // A middle dot the author already typed is left as-is.
        $this->assertSame('CuSO<sub>4</sub>·5H<sub>2</sub>O', formatter::format('CuSO4·5H2O'));

        // Spaces around the separator are normalised away.
        $this->assertSame('CuSO<sub>4</sub>·5H<sub>2</sub>O', formatter::format('CuSO4 . 5H2O'));
    }

    public function test_hydrate_dot_does_not_touch_ordinary_periods(): void {
        // Sentence-ending period after a formula.
        $this->assertSame(
            'The salt is CaCl<sub>2</sub>. It dissolves in H<sub>2</sub>O.',
            formatter::format('The salt is CaCl2. It dissolves in H2O.')
        );
        // A decimal that happens to abut "H2O": the water is still formatted,
        // but the "." is not turned into a hydrate dot.
        $this->assertStringNotContainsString('·', formatter::format('Add 2.5H2O of solution'));
        // A version number followed by "H2O" later in the sentence.
        $this->assertStringNotContainsString('·', formatter::format('Moodle 3.5 needs H2O'));
    }

    public function test_scientific_notation_e_form(): void {
        // The "E"/"e" form, with and without a decimal mantissa and with
        // either sign (or none) on the exponent. A leading "+" on the
        // exponent is dropped; a "-" is kept.
        $this->assertSame('6.02 × 10<sup>23</sup>', formatter::format('6.02E23'));
        $this->assertSame('6.02 × 10<sup>23</sup>', formatter::format('6.02e23'));
        $this->assertSame('1 × 10<sup>10</sup>', formatter::format('1E10'));
        $this->assertSame('1.6 × 10<sup>-19</sup>', formatter::format('1.6e-19'));
        $this->assertSame('3 × 10<sup>8</sup>', formatter::format('3e+8'));
        $this->assertStringNotContainsString('E', formatter::format('6.02E23'));
    }

    public function test_scientific_notation_explicit_times_form(): void {
        // The explicit form: "x", "*" or a real multiplication sign, with optional spaces.
        $this->assertSame('6.02 × 10<sup>23</sup>', formatter::format('6.02x10^23'));
        $this->assertSame('6.02 × 10<sup>23</sup>', formatter::format('6.02 x 10^23'));
        $this->assertSame('6.02 × 10<sup>23</sup>', formatter::format('6.02*10^23'));
        $this->assertSame('6.02 × 10<sup>23</sup>', formatter::format('6.02 × 10^23'));
        $this->assertSame('9.11 × 10<sup>-31</sup>', formatter::format('9.11x10^-31'));
        $this->assertStringNotContainsString('^', formatter::format('6.02x10^23'));
    }

    public function test_scientific_notation_bare_power_of_ten(): void {
        $this->assertSame('10<sup>23</sup>', formatter::format('10^23'));
        $this->assertSame('10<sup>-3</sup>', formatter::format('10^-3'));
        $this->assertSame(
            'There are about 10<sup>23</sup> molecules per mole.',
            formatter::format('There are about 10^23 molecules per mole.')
        );
    }

    public function test_scientific_notation_in_a_sentence_and_next_to_chemistry(): void {
        $this->assertSame(
            'One mole contains 6.02 × 10<sup>23</sup> particles.',
            formatter::format('One mole contains 6.02E23 particles.')
        );
        $this->assertSame(
            'K = 1.8 × 10<sup>-5</sup> for CH<sub>3</sub>COOH',
            formatter::format('K = 1.8x10^-5 for CH3COOH')
        );
    }

    public function test_scientific_notation_at_the_end_of_a_sentence(): void {
        $this->assertSame('K<sub>a</sub> is 1.8 × 10<sup>-5</sup>.', formatter::format('Ka is 1.8 x 10^-5.'));
        $this->assertSame('About 6.02 × 10<sup>23</sup>.', formatter::format('About 6.02E23.'));
        $this->assertSame('It rose by 10<sup>3</sup>.', formatter::format('It rose by 10^3.'));
    }

    public function test_scientific_notation_with_a_decimal_power(): void {
        // A caret makes a decimal power of ten unambiguous, e.g. [H3O+] from a pH.
        $this->assertSame('10<sup>-3.25</sup>', formatter::format('10^-3.25'));
        $this->assertSame('1.8 × 10<sup>-4.5</sup>', formatter::format('1.8 x 10^-4.5'));
        $this->assertSame('10<sup>0.7</sup>.', formatter::format('10^0.7.'));
        // The E form stays whole-number only.
        $this->assertSame('version 1e2.3 build', formatter::format('version 1e2.3 build'));
    }

    public function test_formulas_glued_to_square_brackets(): void {
        // Concentrations written next to each other, or after a function name.
        $this->assertSame(
            'K<sub>w</sub> = [H<sub>3</sub>O<sup>+</sup>][OH<sup>-</sup>]',
            formatter::format('Kw = [H3O^+][OH^-]')
        );
        $this->assertSame('pH = -log[H<sub>3</sub>O<sup>+</sup>]', formatter::format('pH = -log[H3O^+]'));
        $this->assertSame('K<sub>b</sub> = [OH<sup>-</sup>]/[NH<sub>3</sub>]', formatter::format('Kb = [OH^-]/[NH3]'));
        $this->assertSame('([H<sub>3</sub>O<sup>+</sup>])', formatter::format('([H3O^+])'));
        // A coordination compound still parses as one formula.
        $this->assertSame('K<sub>4</sub>[Fe(CN)<sub>6</sub>]', formatter::format('K4[Fe(CN)6]'));
        // Pieces that aren't formulas stay as typed.
        $this->assertSame('log([A<sup>-</sup>]/[HA])', formatter::format('log([A^-]/[HA])'));
        $this->assertSame('[HA]', formatter::format('[HA]'));
    }

    public function test_formulas_glued_to_a_slash_or_a_prefix(): void {
        $this->assertSame('HOCl/OCl<sup>-</sup>', formatter::format('HOCl/OCl^-'));
        $this->assertSame('n(CH<sub>3</sub>COOH)', formatter::format('n(CH3COOH)'));
        // Brackets inside the outer pair.
        $this->assertSame('(NH<sub>3</sub>(aq))', formatter::format('(NH3(aq))'));
        // Units and nuclear notation are unaffected.
        $this->assertSame('mol/L', formatter::format('mol/L'));
        $this->assertStringContainsString('<sup>238</sup><sub>92</sub>', formatter::format('238/92U'));
        $this->assertSame('(a)(b)', formatter::format('(a)(b)'));
    }

    public function test_scientific_notation_false_positives_are_left_untouched(): void {
        // An "e" glued to letters is not scientific notation - and neither
        // is an element symbol that merely contains an "e".
        $this->assertSame('cafe123', formatter::format('cafe123'));
        $this->assertSame('abc1e5xyz', formatter::format('abc1e5xyz'));
        $this->assertSame('Fe<sub>2</sub>O<sub>3</sub>', formatter::format('Fe2O3'));
        $this->assertSame('Ne<sub>2</sub>', formatter::format('Ne2'));
        // A decimal after the exponent breaks the match.
        $this->assertSame('version 1e2.3 build', formatter::format('version 1e2.3 build'));
        $this->assertSame('10^5.5.3', formatter::format('10^5.5.3'));
        // An "x10" with no mantissa is left alone.
        $this->assertSame('buy 3 get x10 points', formatter::format('buy 3 get x10 points'));
        // A caret that is not a power of ten is still a superscript (see test_kinetics_and_math_notation).
        $this->assertSame('a<sup>b</sup> and 2<sup>n</sup>', formatter::format('a^b and 2^n'));
        $this->assertTrue(formatter::has_changes('6.02E23', formatter::format('6.02E23')));
        $this->assertFalse(formatter::has_changes('version 1e2.3 build', formatter::format('version 1e2.3 build')));
    }

    public function test_full_equations_with_arrows(): void {
        $this->assertSame(
            'H<sub>2</sub> + O<sub>2</sub> → H<sub>2</sub>O',
            formatter::format('H2 + O2 -> H2O')
        );
        $this->assertSame(
            'H<sub>2</sub> + O<sub>2</sub> → H<sub>2</sub>O',
            formatter::format('H2 + O2 --> H2O')
        );
        $this->assertSame(
            'N<sub>2</sub> + 3H<sub>2</sub> ⇌ 2NH<sub>3</sub>',
            formatter::format('N2 + 3H2 <=> 2NH3')
        );
        $this->assertSame(
            'N<sub>2</sub> + 3H<sub>2</sub> ⇌ 2NH<sub>3</sub>',
            formatter::format('N2 + 3H2 <-> 2NH3')
        );
        $this->assertSame(
            '2NaCl(s) + H<sub>2</sub>SO<sub>4</sub>(aq) → Na<sub>2</sub>SO<sub>4</sub>(aq) + 2HCl(g)',
            formatter::format('2NaCl(s) + H2SO4(aq) -> Na2SO4(aq) + 2HCl(g)')
        );
    }

    public function test_false_positives_are_left_untouched(): void {
        $this->assertSame('In 2024', formatter::format('In 2024'));
        $this->assertSame('In', formatter::format('In'));
        $this->assertSame('As', formatter::format('As'));
        $this->assertSame('At', formatter::format('At'));
        $this->assertSame('US', formatter::format('US'));
        $this->assertSame('COVID19', formatter::format('COVID19'));
        $this->assertSame('NASA', formatter::format('NASA'));
        $this->assertSame(
            'A quick note about H<sub>2</sub>O and CO<sub>2</sub> levels.',
            formatter::format('A quick note about H2O and CO2 levels.')
        );
    }

    public function test_html_escaping(): void {
        $this->assertSame(
            '&lt;script&gt;alert(1)&lt;/script&gt;',
            formatter::format('<script>alert(1)</script>')
        );
    }

    public function test_empty_input(): void {
        $this->assertSame('', formatter::format(''));
    }

    public function test_has_changes(): void {
        $this->assertTrue(formatter::has_changes('H2O', formatter::format('H2O')));
        $this->assertFalse(formatter::has_changes('In 2024', formatter::format('In 2024')));

        // A pure arrow conversion has no <sub>/<sup> at all, but it is
        // still a real change and must be reported as one.
        $this->assertTrue(formatter::has_changes('A -> B', formatter::format('A -> B')));
    }

    public function test_parse_overrides(): void {
        $raw = "IT = I<sub>2</sub>T\n# a comment line\n\nNaOH=NaOH\n  Cl2  =  weird spacing \n";
        $this->assertSame([
            'IT' => 'I<sub>2</sub>T',
            'NaOH' => 'NaOH',
            'Cl2' => 'weird spacing',
        ], formatter::parse_overrides($raw));
    }

    public function test_parse_overrides_ignores_malformed_lines(): void {
        $this->assertSame([], formatter::parse_overrides("no equals sign here\n=noleftside\n   \n"));
    }

    public function test_override_forces_a_specific_rendering(): void {
        $this->assertSame(
            'I<sub>2</sub>T',
            formatter::format('IT', ['IT' => 'I<sub>2</sub>T'])
        );
    }

    public function test_override_can_exempt_text_from_automatic_conversion(): void {
        // Mapping a token to itself suppresses what the automatic rules
        // would otherwise have done to it.
        $this->assertSame('H2O', formatter::format('H2O', ['H2O' => 'H2O']));
    }

    public function test_override_wins_over_scientific_notation(): void {
        // An exact-match override on a scientific-notation token takes
        // precedence over the automatic conversion, and mapping it to
        // itself exempts it entirely.
        $this->assertSame(
            '10<sup>23</sup> (Avogadro)',
            formatter::format('10^23', ['10^23' => '10<sup>23</sup> (Avogadro)'])
        );
        $this->assertSame('10^23', formatter::format('10^23', ['10^23' => '10^23']));
    }

    public function test_override_does_not_affect_unrelated_text(): void {
        $this->assertSame(
            'Water is H<sub>2</sub>O.',
            formatter::format('Water is H2O.', ['IT' => 'I<sub>2</sub>T'])
        );
    }

    public function test_override_matches_the_whole_candidate_span_only(): void {
        // Token "H2O" embedded in a longer run of letters/digits is scanned as
        // one candidate span ("SuperH2OThing"), which does not equal the
        // override token "H2O" - so it is left completely alone, same as
        // any other unrecognised word.
        $this->assertSame(
            'SuperH2OThing',
            formatter::format('SuperH2OThing', ['H2O' => 'OVERRIDDEN'])
        );

        // A leading stoichiometric coefficient makes the scanned candidate
        // span "2H2O", not "H2O", so the override does not apply here
        // either - the automatic rules format it normally instead.
        $this->assertSame(
            '2H<sub>2</sub>O',
            formatter::format('2H2O', ['H2O' => 'OVERRIDDEN'])
        );
    }

    public function test_kinetics_and_math_notation(): void {
        // Leftover carets become superscripts once every chemistry rule has run.
        $this->assertSame('Rate = k[A]<sup>2</sup>[B]', formatter::format('Rate = k[A]^2[B]'));
        $this->assertSame('M<sup>-1</sup> s<sup>-1</sup>', formatter::format('M^-1 s^-1'));
        $this->assertSame('R<sup>+</sup> + OH<sup>-</sup> → ROH', formatter::format('R^+ + OH^- -> ROH'));
        // Ions keep their own handling.
        $this->assertSame('SO<sub>4</sub><sup>2-</sup>', formatter::format('SO4^2-'));
        // Kinetics symbols and underscore subscripts.
        $this->assertSame('E<sub>a</sub>/R', formatter::format('Ea/R'));
        $this->assertSame('t<sub>1/2</sub> = 0.693/k', formatter::format('t1/2 = 0.693/k'));
        $this->assertSame('[NO<sub>2</sub>]<sub>0</sub>', formatter::format('[NO2]_0'));
        $this->assertSame('k<sub>2</sub>', formatter::format('k_2'));
        // Ordinary words and question-variable placeholders are left alone.
        $this->assertSame('my_file and Each', formatter::format('my_file and Each'));
        $this->assertSame('{T_K} K, 10^-{pH}, {Ea_t}', formatter::format('{T_K} K, 10^-{pH}, {Ea_t}'));
    }
}
