/**
 * @module ModulePersons
 */

import {
    DotType,
    CornerSquareType,
    CornerDotType,
} from 'qr-code-styling';

/** All fields of a vCard 3.0 contact. Every field is optional. */
export interface VCardData {
    firstName?: string;
    lastName?: string;
    /** Middle name */
    middleName?: string;
    /** Name prefix, e.g. "Dr." */
    prefix?: string;
    /** Name suffix, e.g. "Jr." */
    suffix?: string;
    /** Company / organisation */
    organization?: string;
    /** Job title */
    title?: string;
    /** Work e-mail */
    email?: string;
    /** Work phone */
    phone?: string;
    /** Home phone */
    home?: string;
    /** Other phone */
    other?: string;
    /** Mobile / cell phone */
    mobile?: string;
    /** Fax number */
    fax?: string;
    /** Street address */
    street?: string;
    city?: string;
    /** State / province */
    state?: string;
    zip?: string;
    country?: string;
    /** Personal website URL */
    website?: string;
    /** Birthday in ISO format YYYY-MM-DD */
    birthday?: string;
    /** Arbitrary note */
    note?: string;
}

/** Options that control QR code appearance. */
export interface VCardQrOptions {
    /** Pixel size of the rendered QR code (default: 260) */
    size?: number;
    /** Dark module colour (default: '#000000') */
    darkColor?: string;
    /** Light module colour (default: '#ffffff') */
    lightColor?: string;
    /** Error-correction level: L | M | Q | H (default: 'M') */
    errorCorrectionLevel?: 'L' | 'M' | 'Q' | 'H';
}

export interface VCardQRStyledOptions {
    /** Rendered canvas size in px (width = height). Default: 280 */
    size?: number;
    /** Primary dot color. Default: '#1a1a2e' */
    dotColor?: string;
    /** Dot style. Default: 'rounded' */
    dotType?: DotType;
    /** Corner-square style. Default: 'extra-rounded' */
    cornerSquareType?: CornerSquareType;
    /** Corner-dot style. Default: 'dot' */
    cornerDotType?: CornerDotType;
    /** Background color. Default: '#ffffff' */
    backgroundColor?: string;
    /** Optional logo URL to embed in the center */
    logoUrl?: string;
    /** Logo size ratio 0–1. Default: 0.3 */
    logoSizeRatio?: number;
    /** Error-correction level. Default: 'M' */
    errorCorrectionLevel?: 'L' | 'M' | 'Q' | 'H';
}