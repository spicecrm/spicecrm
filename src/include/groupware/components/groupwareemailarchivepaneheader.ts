/**
 * @module ModuleGroupware
 */
import {Component, ChangeDetectorRef, ChangeDetectionStrategy} from '@angular/core';

import {GroupwareService} from '../../../include/groupware/services/groupware.service';
import {language} from "../../../services/language.service";

/**
 * Header component for the add-in.
 */
@Component({
    selector: 'groupware-email-archive-pane-header',
    templateUrl: '../templates/groupwareemailarchivepaneheader.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GroupwareEmailArchivePaneHeader {

    constructor(
        public language: language,
        public groupware: GroupwareService,
        public cdRef: ChangeDetectorRef
    ) {}

    /**
     * Archives an email in SpiceCRM.
     */
    public archive() {
        this.groupware.archiveEmail().subscribe({
            next: () => this.cdRef.detectChanges(),
            error: () => this.cdRef.detectChanges(),
        });
    }

    /**
     * Check if there are any beans to be archived.
     */
    get canArchive() {
        return this.groupware.archiveto.length > 0;
    }
}
