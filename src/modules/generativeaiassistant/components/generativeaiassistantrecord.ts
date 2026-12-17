/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, inject, input, OnInit, signal} from '@angular/core';
import {model} from '../../../services/model.service';

/**
 * a bordered link to an existing record with its module icon and summary text, with the standard record popover on hover
 */
@Component({
    selector: 'generative-ai-assistant-record',
    templateUrl: '../templates/generativeaiassistantrecord.html',
    providers: [model],
    standalone: false
})
export class GenerativeAIAssistantRecord implements OnInit {

    /**
     * module of the record
     */
    public module = input.required<string>();

    /**
     * id of the record
     */
    public id = input.required<string>();

    /**
     * the model of the record
     */
    private model = inject(model);

    /**
     * true while the record is loading
     */
    public loading = signal<boolean>(true);

    /**
     * the summary text of the record, the id until it is loaded
     */
    public summaryText = signal<string>('');

    /**
     * loads the record
     */
    public ngOnInit(): void {
        this.model.module = this.module();
        this.model.id = this.id();
        this.summaryText.set(this.id());

        this.model.getData().subscribe({
            next: () => {
                this.summaryText.set(this.model.getField('summary_text') || this.id());
                this.loading.set(false);
            },
            error: () => this.loading.set(false)
        });
    }
}
