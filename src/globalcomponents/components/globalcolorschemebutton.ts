/**
 * @module GlobalComponents
 */
import {Component, computed, inject, OnInit} from '@angular/core';
import {SldsColorScheme, SldsService} from '../../services/slds.service';
import {userpreferences} from '../../services/userpreferences.service';
import {toast} from '../../services/toast.service';
import {language} from '../../services/language.service';
import {ColorSchemeOptionI} from '../interfaces/globalcomponents.interfaces';

/**
 * one button with the icon of the current colour scheme that opens the other two schemes to choose from; starts in the system scheme when the browser has none stored
 */
@Component({
    selector: 'global-color-scheme-button',
    templateUrl: '../templates/globalcolorschemebutton.html',
    standalone: false
})
export class GlobalColorSchemeButton implements OnInit {
    /**
     * the service that renders the colour scheme
     */
    public slds = inject(SldsService);

    /**
     * the user preferences, a logged in user keeps the chosen scheme there
     */
    private userprefs = inject(userpreferences);

    /**
     * the toast service
     */
    private toast = inject(toast);

    /**
     * the language service
     */
    private language = inject(language);

    /**
     * the colour schemes the button offers
     */
    private readonly options: ColorSchemeOptionI[] = [
        {colorScheme: SldsColorScheme.light, label: 'LBL_LIGHT_MODE'},
        {colorScheme: SldsColorScheme.dark, label: 'LBL_DARK_MODE'},
        {colorScheme: SldsColorScheme.system, label: 'LBL_SYSTEM'}
    ];

    /**
     * the label of the current colour scheme, the title of the button
     */
    public activeLabel = computed<string>(() => this.options.find(option => option.colorScheme === this.slds.colorScheme())?.label ?? 'LBL_APPEARANCE');

    /**
     * the colour schemes other than the current one, offered in the dropdown
     */
    public otherOptions = computed<ColorSchemeOptionI[]>(() => this.options.filter(option => option.colorScheme !== this.slds.colorScheme()));

    /**
     * starts in the system scheme when the browser has none stored
     */
    public ngOnInit(): void {
        this.slds.applyDefaultColorScheme(SldsColorScheme.system);
    }

    /**
     * renders the application in the chosen scheme, a logged in user also keeps it in the user preferences
     * @param colorScheme
     */
    public select(colorScheme: SldsColorScheme): void {
        this.userprefs.setColorScheme(colorScheme).subscribe({
            error: () => this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error')
        });
    }
}
