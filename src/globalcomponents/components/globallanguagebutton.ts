/**
 * @module GlobalComponents
 */
import {Component, computed, inject} from '@angular/core';
import {toSignal} from '@angular/core/rxjs-interop';
import {language} from '../../services/language.service';
import {LanguageOptionI} from '../interfaces/globalcomponents.interfaces';

/**
 * one round button with the short code of the current language that opens the other available languages to choose from; hidden when the system has only one language
 */
@Component({
    selector: 'global-language-button',
    templateUrl: '../templates/globallanguagebutton.html',
    standalone: false
})
export class GlobalLanguageButton {
    /**
     * the language service
     */
    private language = inject(language);

    /**
     * the current language, notifies on every load of translations, also when they are loaded again for the same language, since the available languages come with them
     */
    private currentLanguage = toSignal<string, string>(this.language.currentlanguage$, {initialValue: this.language.currentlanguage, equal: () => false});

    /**
     * the available languages of the system
     */
    private options = computed<LanguageOptionI[]>(() => {
        this.currentLanguage();
        const languages: {language_code: string, language_name: string}[] = this.language.languagedata.languages?.available ?? [];

        return languages.map(availableLanguage => this.toOption(availableLanguage.language_code, availableLanguage.language_name));
    });

    /**
     * the current language, shown in the button
     */
    public activeOption = computed<LanguageOptionI | undefined>(() => this.options().find(option => option.code === this.currentLanguage()));

    /**
     * the languages other than the current one, offered in the dropdown
     */
    public otherOptions = computed<LanguageOptionI[]>(() => this.options().filter(option => option.code !== this.currentLanguage()));

    /**
     * switches to the chosen language and reloads its translations
     * @param languageCode
     */
    public select(languageCode: string): void {
        this.language.switchPublicLanguage(languageCode).subscribe();
    }

    /**
     * the option of a language, named by its LANG_ label when it has one
     * @param code e.g. de_DE
     * @param name the name of the language in the system languages
     */
    private toOption(code: string, name: string): LanguageOptionI {
        const nameLabel = 'LANG_' + code.toUpperCase();
        const translatedName = this.language.getLabel(nameLabel);

        return {code, shortCode: code.split('_')[0].toUpperCase(), name: translatedName && translatedName !== nameLabel ? translatedName : name};
    }
}
