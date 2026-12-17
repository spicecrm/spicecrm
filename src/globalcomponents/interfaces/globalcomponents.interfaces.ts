import {SldsColorScheme} from "../../services/slds.service";

/**
 * oauth2 config consumed by OAuth2Service; client_secret is never sent to the frontend
 */
export interface Auth2ServiceConfigI {
    client_id: string;
    scope: string;
    /**
     * e.g. https://demo.spicecrm.com/oauth2redirect.html or /oauth2redirect
     */
    redirect_uri: string;
    token_endpoint: string;
    userinfo_endpoint: string;
    login_url: string;
    with_login_hint?: boolean;
}
/**
 * reflects authentication_services joined with the sysauthconfig dictionary fields (client_secret is never sent to the frontend)
 */
export interface AuthServiceI {
    issuer: string;
    name: string;
    icon: string;
    sequence: number;
    issuer_url: string;
    client_id: string;
    scope: string;
    login_url: string;
    token_endpoint: string;
    userinfo_endpoint: string;
    /**
     * e.g. https://demo.spicecrm.com/oauth2redirect.html or /oauth2redirect
     */
    redirect_uri: string;
    with_login_hint?: boolean;
}

/**
 * token response data
 */
export interface TokenObjectI {
    access_token: string,
    refresh_token?: string,
    valid_until?: string
}

/**
 * two factory authentication config object
 */
export interface Config2FAI {
    sms: boolean;
    email: boolean;
    onlogin: {
        enforced: 'always' | 'device_change' | '',
        method: 'sms' | 'one_time_password' | 'email' | 'user_defined';
        trustenabled: boolean
    };
}

/**
 * a user's secrets-vault keypair, derived deterministically from their passkey - the private key
 * never leaves this session's memory and is never persisted anywhere
 */
export interface SecretsKeyPairI {
    privateKey: CryptoKey;
    publicKeyBase64: string;
}

/**
 * one secret's decrypted DEK-wrapping outcome, ready to be sent to the backend as a grant row
 */
export interface SecretGrantWrapI {
    wrappedDek: string;
    dekIv: string;
    ephemeralPublicKey: string;
}

/**
 * one user's wrapped DEK, ready to be sent to the backend as a grant row
 */
export interface SecretUserGrantWrapI extends SecretGrantWrapI {
    userId: string;
}

/**
 * why a secrets-vault operation failed in the browser, each mapped to a label explaining it to the user
 */
export type SecretsVaultErrorCodeT = 'notSupported' | 'passkeyFailed' | 'noMatchingKey' | 'noAccess' | 'recipientsWithoutKey';
/**
 * a single optional 2FA method the user can request a new code with
 */
export interface Optional2FAMethodI {
    value: string;
    label: string;
    address: string;
}

/**
 * the optional 2FA methods the user can request a new code with
 */
export interface Optional2FAMethodsI {
    sms?: Optional2FAMethodI;
    email?: Optional2FAMethodI;
}

/**
 * a registered passkey of the user
 */
export interface PasskeyRegistrationI {
    id: string;
    name: string;
    metadata: { name: string, icon_light: string, icon_dark: string };
}

/**
 * the create args of the passkey registration ceremony, binary values are base64 encoded until converted for the browser
 */
export interface PasskeyCreateArgsI {
    success?: boolean;
    msg?: string;
    secret: string;
    publicKey: PublicKeyCredentialCreationOptions;
}

/**
 * the result of processing a created passkey credential
 */
export interface PasskeyProcessCreateResultI extends PasskeyRegistrationI {
    success: boolean;
    msg?: string;
    credentialId: string;
}

/**
 * username and password credentials emitted by the login form
 */
export interface LoginPasswordCredentialsI {
    type: 'credentials';
    username: string;
    password: string;
    code2fa?: string;
    rememberDevice: boolean;
    keepMeLoggedIn: boolean;
}

/**
 * token credentials (oauth2, passkey) emitted by the login form
 */
export interface LoginTokenCredentialsI {
    type: 'token';
    issuer: string;
    tokenObject: TokenObjectI;
    username?: string;
}

/**
 * the credentials emitted by the login form
 */
export type LoginCredentialsI = LoginPasswordCredentialsI | LoginTokenCredentialsI;

/**
 * the error of a failed login
 */
export interface LoginErrorI {
    /**
     * the reason: 1 invalid user or password, 2 password expired, 3 invalid token, 4 2FA code required, 7 no 2FA method selected, 12 TOTP authentication required
     */
    errorCode: number;
    /**
     * the message of the backend
     */
    message: string;
    /**
     * further details, e.g. the 2FA methods the user can choose from
     */
    details?: {optional2FAMethods?: Optional2FAMethodsI};
}

/**
 * a colour scheme the color scheme button offers
 */
export interface ColorSchemeOptionI {
    /**
     * the scheme the application renders in when the option is chosen
     */
    colorScheme: SldsColorScheme;
    /**
     * the label of the option, e.g. LBL_DARK_MODE
     */
    label: string;
}

/**
 * a language the language button offers
 */
export interface LanguageOptionI {
    /**
     * the code of the language, e.g. de_DE
     */
    code: string;
    /**
     * the language part of the code in capitals, shown in the button, e.g. DE
     */
    shortCode: string;
    /**
     * the name of the language, e.g. Deutsch
     */
    name: string;
}
