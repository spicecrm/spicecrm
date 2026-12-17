/**
 * @module SystemComponents
 */
import {AfterViewInit, Component, EventEmitter, Input, OnInit, Output, SimpleChanges, ChangeDetectionStrategy, input} from "@angular/core";
import {language} from "../../services/language.service";

/**
 * @ignore
 */
declare var _: any;


@Component({
    selector: "system-module-tree",
    templateUrl: "../templates/systemmoduletree.html",
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class SystemModuleTree implements AfterViewInit {

    /**
     * enable displaying the audit fields
     */
    @Input() public displayAuditFields: boolean = false;

    /**
     * enable displaying the relationship fields
     */
    @Input() public displayRelationshipFields: boolean = false;

    /**
     * the module to start from
     */
    @Input() public module: string;

    /**
     * when set, only nodes of this module can be selected and are highlighted, all other nodes can only be expanded
     */
    public selectableModule = input<string>();

    /**
     * when true, the first level below the start module is loaded and expanded right away
     */
    public expandRoot = input<boolean>(false);

    /**
     * event emitter when an item is selected
     */
    @Output() public itemSelected: EventEmitter<any> = new EventEmitter<any>();

    public selectedNodeId: string = '';
    /**
     * if nodes are loading
     */
    public isLoading = false;

    constructor(public language: language) {

    }

    /**
     * emit the root path
     */
    public ngAfterViewInit(): void {
        this.selectedNodeId = 'root';
        this.itemSelected.emit({path: 'root:' + this.module, module: this.module, nodeId: 'root'});
    }

    public emitSelected(data) {
        this.selectedNodeId = data.nodeId;
        this.itemSelected.emit(data);
    }
}
