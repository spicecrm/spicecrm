/**
 * @module WorkbenchModule
 */
import {Component, computed, effect, inject, input, OnInit, signal, untracked} from '@angular/core';
import {dictionarymanager} from '../services/dictionarymanager.service';
import {ErmViewerService} from '../services/ermviewer.service';

/**
 * the ERM viewer itself: the definitions on the left, the diagram in the middle and the details of the selection on the right, built from the dictionary the surrounding dictionary manager loaded
 */
@Component({
    selector: 'dictionary-erm-viewer-main',
    templateUrl: '../templates/dictionaryermviewermain.html',
    providers: [ErmViewerService],
    standalone: false
})
export class DictionaryErmViewerMain implements OnInit {
    /**
     * the dictionary definition opened in the focus view once the dictionary is loaded, the overview when none is given
     */
    public focusDefinitionId = input<string>();
    /**
     * whether the viewer is embedded in a modal, which leaves out the page header and uses a fixed height
     */
    public isEmbedded = input<boolean>(false);
    /**
     * the dictionary manager holding the loaded dictionary
     */
    private dictionarymanager = inject(dictionarymanager);
    /**
     * the ERM viewer service
     */
    public ermviewer = inject(ErmViewerService);
    /**
     * the number of modules
     */
    public moduleCount = computed<number>(() => this.ermviewer.entities().filter(entity => entity.type === 'module').length);
    /**
     * the number of definitions, templates excluded
     */
    public definitionCount = computed<number>(() => this.ermviewer.entities().filter(entity => entity.type !== 'template').length);
    /**
     * the number of fields of all definitions
     */
    public fieldCount = computed<number>(() => this.ermviewer.entities().reduce((sum, entity) => sum + entity.fields.length, 0));
    /**
     * whether the viewer covers the whole browser window
     */
    public isFullscreen = signal<boolean>(false);
    /**
     * whether an entity or relationship is selected, which shows the details panel
     */
    public hasSelection = computed<boolean>(() => !!this.ermviewer.selectedId() || !!this.ermviewer.selectedEdge());
    /**
     * builds the model once the dictionary is loaded and focuses the given definition
     */
    private initializeOnLoad = effect(() => {
        if (!this.dictionarymanager.isLoaded()) return;
        const focusId = this.focusDefinitionId();
        untracked(() => {
            this.ermviewer.initialize();
            if (focusId) this.ermviewer.focusOn(focusId);
        });
    });

    /**
     * starts with the list of definitions folded when embedded in a modal
     */
    public ngOnInit(): void {
        if (this.isEmbedded()) this.ermviewer.isListOpen.set(false);
    }
}
