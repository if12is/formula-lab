/**
 * H-06: actual fill = nominal fill + overfill, and the mL <-> g conversion with the MEASURED product density.
 *
 *   actual = nominal x (1 + overfill% / 100)          (same unit as the nominal: mL, L, g or kg)
 *   mass g = volume mL x density g/mL                  volume mL = mass g / density g/mL
 *
 * Overfill % and headspace are inputs (user or formula); there is no default and no built-in minimum fill rule (the ES 2295 minimum is
 * N-11, a standard text the owner has not bought yet). A missing overfill, density or capacity is a `missing` gap, never a zero and never
 * an assumed 1.0 g/mL. An explicit overfill of 0 is a value. Pure decimal.js, no clock, no randomness.
 */
import type { SourcedValue } from '../contract';
import { dec } from '../core/decimal';
import { dimensionOf, type Quantity } from '../core/quantity';
import { flatMap, missing, ok, type Result } from '../core/result';
import { INPUT_REASONS, resolveUserNumber } from '../sourced-input';
import { resolveDensity, type ConfidencePolicy } from '../trace/sourced';
import { inputLeaf, sourcedLeaf, traced, type Traced } from '../trace/trace';
import { checkFill, type FillCheck, type Headspace } from '../packaging-check/fill';
import type { SourcedScalar } from '../core/parse';

export const FILL_REASONS = {
  NOMINAL_INVALID: 'fill.nominal_must_be_positive_mass_or_volume',
  VOLUME_REQUIRED: 'fill.volume_required',
  MASS_REQUIRED: 'fill.mass_required',
} as const;

export interface ActualFillInput {
  containerId?: string;
  /** Nominal fill: a mass or a volume. A SourcedValue keeps its source and confidence in the trace. */
  nominal: Quantity | SourcedValue;
  /** Overfill as % of the nominal (user or formula input, no default). */
  overfillPct: string | undefined;
}

export interface ActualFill {
  nominal: Traced;
  /** The overfill amount in the nominal's unit. */
  overfill: Traced;
  /** nominal + overfill, in the nominal's unit. */
  actual: Traced;
}

function nominalLeaf(nominal: Quantity | SourcedValue, label: string): Traced {
  return 'sourceId' in nominal ? sourcedLeaf(label, nominal) : inputLeaf(label, nominal.value, nominal.unit);
}

/** actual fill = nominal x (1 + overfill%/100), in the nominal's own unit. */
export function actualFill(input: ActualFillInput): Result<ActualFill> {
  const id = input.containerId;
  const unit = input.nominal.unit;
  const dimension = dimensionOf(unit);
  if ((dimension !== 'mass' && dimension !== 'volume') || dec(input.nominal.value).lte(0)) {
    return missing([{ materialId: id, property: 'nominal', reason: FILL_REASONS.NOMINAL_INVALID }]);
  }
  const overfill =
    input.overfillPct === undefined
      ? missing<never>([{ materialId: id, property: 'overfillPct', reason: INPUT_REASONS.MISSING }])
      : resolveUserNumber(input.overfillPct, { materialId: id, property: 'overfillPct', label: 'Overfill (% of nominal)', unit: '%', min: '0' });
  if (!overfill.ok) {
    return overfill;
  }
  const nominal = nominalLeaf(input.nominal, `Nominal fill (${unit})`);
  const extra = traced('mul', `Overfill amount (${unit}) = nominal x overfill% / 100`, dec(input.nominal.value).mul(overfill.value.value).div(100), unit, [nominal, overfill.value.leaf]);
  const actual = traced('add', `Actual fill (${unit}) = nominal + overfill`, dec(input.nominal.value).plus(dec(extra.value)), unit, [nominal, extra]);
  return ok({ nominal, overfill: extra, actual });
}

/** Mass in grams of a volume of product, by the measured density (required). */
export function fillMassFromVolume(volume: Quantity, density: SourcedValue | undefined, policy: ConfidencePolicy, id?: string): Result<Traced> {
  if (dimensionOf(volume.unit) !== 'volume' || volume.value.lte(0)) {
    return missing([{ materialId: id, property: 'volume', reason: FILL_REASONS.VOLUME_REQUIRED }]);
  }
  const d = resolveDensity(id, 'productDensity', density, policy, 'Measured product density (g/mL)');
  return flatMap(d, (resolved) => {
    const ml = dec(volume.to('mL').value);
    const volumeLeaf = inputLeaf('Fill volume (mL)', ml, 'mL');
    return ok(traced('mul', 'Fill mass (g) = volume x density', ml.mul(dec(resolved.ref.value)), 'g', [volumeLeaf, resolved.leaf]));
  });
}

/** Volume in mL of a mass of product, by the measured density (required). */
export function volumeFromMass(mass: Quantity, density: SourcedValue | undefined, policy: ConfidencePolicy, id?: string): Result<Traced> {
  if (dimensionOf(mass.unit) !== 'mass' || mass.value.lte(0)) {
    return missing([{ materialId: id, property: 'mass', reason: FILL_REASONS.MASS_REQUIRED }]);
  }
  const d = resolveDensity(id, 'productDensity', density, policy, 'Measured product density (g/mL)');
  return flatMap(d, (resolved) => {
    const g = dec(mass.to('g').value);
    const massLeaf = inputLeaf('Fill mass (g)', g, 'g');
    return ok(traced('div', 'Fill volume (mL) = mass / density', g.div(dec(resolved.ref.value)), 'mL', [massLeaf, resolved.leaf]));
  });
}

export interface HeadspaceCheckInput {
  containerId?: string;
  /** The fill that goes into the container (normally the ACTUAL fill with overfill): a volume, or a mass with a density. */
  fill: Quantity;
  productDensity?: SourcedValue;
  /** Brimful capacity of the container spec, mL, sourced. */
  brimfulMl: SourcedScalar | undefined;
  headspace: Headspace | undefined;
  policy: ConfidencePolicy;
}

/**
 * H-07 on the ACTUAL fill: does `fill` fit the container's brimful capacity minus the required headspace? Missing capacity, headspace or
 * (for a mass fill) density gives UNKNOWN with the gaps, never PASS.
 */
export function headspaceCheck(input: HeadspaceCheckInput): FillCheck {
  return checkFill({
    containerId: input.containerId,
    nominal: input.fill,
    productDensity: input.productDensity,
    brimfulMl: input.brimfulMl,
    headspace: input.headspace,
    policy: input.policy,
  });
}

/** Both conversions of one fill as grams and millilitres, for a report: needs the density. */
export function fillBothWays(fill: Quantity, density: SourcedValue | undefined, policy: ConfidencePolicy, id?: string): Result<{ mL: Traced; g: Traced }> {
  const dimension = dimensionOf(fill.unit);
  if (dimension === 'volume') {
    const g = fillMassFromVolume(fill, density, policy, id);
    return flatMap(g, (grams) => ok({ mL: inputLeaf('Fill volume (mL)', fill.to('mL').value, 'mL'), g: grams }));
  }
  const ml = volumeFromMass(fill, density, policy, id);
  return flatMap(ml, (millilitres) => ok({ mL: millilitres, g: inputLeaf('Fill mass (g)', fill.to('g').value, 'g') }));
}

