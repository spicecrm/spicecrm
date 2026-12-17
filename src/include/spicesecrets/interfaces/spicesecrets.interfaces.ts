import {SpiceBeanI} from '../../../objectcomponents/interfaces/objectcomponents.interfaces';

/**
 * a user eligible to be granted decrypt access to a secret - only users with a stored
 * secrets-vault encryption public key can appear here
 */
export interface SecretGrantableUserI {
    id: string;
    user_name: string;
    first_name: string;
    last_name: string;
}

/**
 * one recipient's wrapped DEK, sent to the backend as part of a secret's create/grant payload
 */
export interface SecretGrantPayloadI {
    userId: string;
    wrappedDek: string;
    dekIv: string;
    ephemeralPublicKey: string;
}

/**
 * the reveal() endpoint's response: a secret's ciphertext and the current user's own wrapped DEK
 */
export interface SecretRevealResponseI {
    ciphertext: string;
    iv: string;
    wrappedDek: string;
    dekIv: string;
    ephemeralPublicKey: string;
}

/**
 * a secret's default-loaded "users" relationship data, keyed by granted user id
 */
export interface SecretUsersLinkI {
    beans: Record<string, SecretGrantableUserI>;
}

/**
 * a secret record as shown in the panel's list, including its default-loaded "users" relationship data
 */
export interface SecretListItemI extends SpiceBeanI {
    username?: string;
    created_by: string;
    created_by_user?: {full_name?: string};
    parent_type?: string;
    parent_id?: string;
    parent_name?: string;
    users?: SecretUsersLinkI;
}

/**
 * a secret as shown on a dashlet card, with its ownership, decrypt access and grant count worked out once
 */
export interface SecretCardI {
    secret: SecretListItemI;
    isOwner: boolean;
    canDecrypt: boolean;
    grantCount: number;
    ownerName: string;
}
