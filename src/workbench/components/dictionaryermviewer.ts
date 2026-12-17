/**
 * @module WorkbenchModule
 */
import {Component} from '@angular/core';
import {dictionarymanager} from '../services/dictionarymanager.service';

/**
 * admin entry of the ERM viewer, loads the dictionary and browses it as an entity relationship model
 */
@Component({
    selector: 'dictionary-erm-viewer',
    templateUrl: '../templates/dictionaryermviewer.html',
    providers: [dictionarymanager],
    standalone: false
})
export class DictionaryErmViewer {
}
