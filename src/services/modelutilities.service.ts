/**
 * @module services
 */
import {Injectable} from "@angular/core";
import {metadata} from "./metadata.service";
import {MathExpressionCompilerService} from "./mathexpressioncompiler";
import {session} from './session.service';

/**
 * @ignore
 */
declare var moment: any;
/**
 * @ignore
 */
declare var _: any;
moment.defaultFormat = "YYYY-MM-DD HH:mm:ss";

@Injectable({
    providedIn: 'root'
})
export class modelutilities {

    constructor(
        public metadata: metadata,
        public mathcomp: MathExpressionCompilerService,
        public session: session
    ) {

    }

    /*
     * for the GUID Generation
     */
    public getRand() {
        return Math.random();
    }

    public S4() {
        /* tslint:disable:no-bitwise */
        return (((1 + this.getRand()) * 0x10000) | 0).toString(16).substring(1);
        /* tslint:enable:no-bitwise */
    }

    public generateGuid() {
        return (this.S4() + this.S4() + "-" + this.S4() + "-" + this.S4() + "-" + this.S4() + "-" + this.S4() + this.S4() + this.S4());
    }

    /**
     * check if the string is a GUID
     * @param param
     */
    public isGuid(param: string): boolean {
        const regexExp: RegExp = new RegExp('^[{]?[0-9a-fA-F]{8}-([0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}[}]?$');
        return regexExp.test(param) == true;
    }

    /**
     * Checks and formats the content of a field when converting its type from 'text' to 'html'.
     * @param value The value of the field to be checked and formatted.
     * @returns The formatted value as an HTML string or the original value.
     */
    public checkHtmlFieldTypeContent(value: string): string {

        const REGEX = {
            lineBreaks: /\r?\n/,
            htmlTags: /(?<!\w)<|>(?!\w)/g
        };

        // Helper function to format plain text with line breaks
        const formatLineBreaks = (text: string): string => {
            return text
                .trim()
                .split(REGEX.lineBreaks)
                .filter(Boolean)
                .map(line => `<div>${line}</div><br>`)
                .join(' ');
        };

        const hasLineBreaks = REGEX.lineBreaks.test(value);
        const hasHtmlTags = REGEX.htmlTags.test(value);

        // Case 1: Only line breaks, no HTML
        if (hasLineBreaks && !hasHtmlTags) {
            return formatLineBreaks(value);
        }

        // Case 2: Only HTML, no line breaks
        if (hasHtmlTags && !hasLineBreaks) {
            return value;
        }

        // Case 3: Both HTML and line breaks
        if (hasHtmlTags && hasLineBreaks) {
            const htmlTagIndex = value.indexOf('<');
            const plainText = value.slice(0, htmlTagIndex).trim();
            const htmlContent = value.slice(htmlTagIndex).trim();

            return formatLineBreaks(plainText) + htmlContent;
        }

        // Default case: No special formatting needed
        return value;
    }

    /*
     Data transition functions
     */
    public backendModel2spice(module: string, modelData: any) {
        let moduleFields = this.metadata.getModuleFields(module);
        for (let field in moduleFields) {
            if (modelData[field]) {
                modelData[field] = this.backend2spice(module, field, modelData[field]);
            }
        }
        return modelData;
    }

    public backend2spice(module: string, field: string, value: any) {
        let fieldDefs = this.metadata.getFieldDefs(module, field);
        if (!fieldDefs || !fieldDefs.type) {
            return value;
        }

        switch (fieldDefs.type) {
            case "date":
                if (moment.isMoment(value)) return value; // check if the object is already a moment object
                let pDate = moment(value); // without a specific time zone, because it´s only a date (without time)
                return pDate.isValid() ? pDate : null;
            case "time":
                if (!value) return null;
                if (moment.isMoment(value)) return value;
                const pTime = moment.utc(`1970-01-01 ${value}`); // without a specific time zone, because it's only a time
                return pTime.isValid() ? pTime : null;
            case "datetime":
            case "datetimecombo":
                if (moment.isMoment(value)) return value; // check if the object is already a moment object
                // The value from the backend is always in UTC.
                // Then we set the time zone by the required time zone of the user (held in the session). This doesn´t change the actual value of the moment. It´s only for displaying/formatting.
                let timeZone = this.session.getSessionData('timezone') || moment.tz.guess(true);
                // set the Time Zone for the Field Value only if the Time Zone is set
                let pDateTime = typeof timeZone == 'string' && timeZone.length > 0 ? moment.utc(value).tz(timeZone) : moment(value);
                return pDateTime.isValid() ? pDateTime : null;
            case "double":
            case "currency":
                return value ? parseFloat(value) : 0;
            case "int":
                return value ? parseInt(value, 10) : 0;
            case "bool":
            case "boolean":
                return value == "1" || value > 0 || value == true ? true : false;
            case "json":
                if (_.isObject(value)) return value;
                if (!value) return {};
                try {
                    return JSON.parse(value);
                } catch (e) {
                    // keep the raw content so it stays visible and editable instead of being replaced by an empty object and saved back over the record
                    return value;
                }
            // todo: type mutlienum!
            case "link":
                if (_.isObject(value) && value.beans && fieldDefs.module) {
                    for (let beanId in value.beans) {
                        value.beans[beanId] = this.backendModel2spice(fieldDefs.module, value.beans[beanId]);
                    }
                }
                return value;
            case "html":
                return this.checkHtmlFieldTypeContent(value);
            default:
                return value;
        }
    }

    public spiceModel2backend(module: string, modelData: any) {
        let retData = {...modelData};
        let moduleFields = this.metadata.getModuleFields(module);
        for (let field in moduleFields) {
            if (modelData.hasOwnProperty(field)) {
                retData[field] = this.spice2backend(module, field, modelData[field]);
            }
        }
        return retData;
    }

    public spice2backend(module: string, field: string, value: any) {

        let fieldDefs = this.metadata.getFieldDefs(module, field);
        if (!fieldDefs || !fieldDefs.type) {
            return value;
        }

        switch (fieldDefs.type) {
            case "relate":
            case "parent":
            case "linked":
            case "linkeduser":
            case "linkedparent":
                // no need to sent that to the backend
                return null;
            case "date":
                if (typeof value === 'string') { // A date field should not be a string, it should be a moment object. Anyway, if it happens, it is handled here.
                    let pDate = moment(value); // We create a moment object from the string (without a specific time zone, because it´s only a date) ...
                    return pDate.isValid() ? pDate.format('YYYY-MM-DD') : ''; // ... to validate it and to format it.
                } else if (value && value._isAMomentObject) { // It is a moment object (the usual case).
                    return value.isValid() ? value.format('YYYY-MM-DD') : ''; // Validate it and format it for the backend (without a specific time zone, because it´s only a date).
                }
                return '';
            case "time":
                if (typeof value === 'string') { // A date field should not be a string, it should be a moment object. Anyway, if it happens, it is handled here.
                    const pTime = moment(value); // We create a moment object from the string (without a specific time zone, because it´s only a date) ...
                    return pTime.isValid() ? pTime.format('HH:mm:ss') : ''; // ... to validate it and to format it.
                } else if (value && value._isAMomentObject) { // It is a moment object (the usual case).
                    return value.isValid() ? value.format('HH:mm:ss') : ''; // Validate it and format it for the backend (without a specific time zone, because it´s only a date).
                }
                return '';
            case "datetime":
            case "datetimecombo":
                // The value from the backend is always in UTC.
                // Then we set the time zone by the configured time zone of the user (held in the session). This doesn´t change the actual value of the moment. It´s only for displaying/formatting.
                if (typeof value === 'string') { // A datetime field should not be a string, it should be a moment object. Anyway, if it happens, it is handled here.
                    let timeZone = this.session.getSessionData('timezone') || moment.tz.guess(true);
                    // set the Time Zone for the Field Value only if the Time Zone is set
                    let pDateTime = typeof timeZone == 'string' && timeZone.length > 0 ? moment(value).tz(timeZone) : moment(value);  // We create a moment object from the string (with the configured time zone of the user) ...
                    return pDateTime.isValid() ? pDateTime.utc().format('YYYY-MM-DD HH:mm:ss') : ''; // ... to validate is and to format it.
                } else if (value && value._isAMomentObject) { // It is a moment object (the usual case).
                    return value.isValid() ? moment(value).utc().format('YYYY-MM-DD HH:mm:ss') : ''; // Validate it and format it for the backend, in UTC.
                }
                return '';
            case "json":
                return !value ? '' : JSON.stringify(value);
            // todo: type mutlienum!
            case "link":
                if (_.isObject(value) && value.beans && fieldDefs.module) {
                    for (let beanId in value.beans) {
                        value.beans[beanId] = this.spiceModel2backend(fieldDefs.module, value.beans[beanId]);
                    }
                }
                return value;
            case "bool":
            case "boolean":
                return value && (value == "1" || value > 0 || value === true) ? '1' : '0';
            default:
                return value;
        }
    }

    public formatDate(d) {
        return moment(d).format("YYYY-MM-DD");
    }

    /*
     * a method to normilzae and clean an account name
     */

    // todo this needs to be moved
    public cleanAccountName(name) {
        let companyNames = ["ag", "gmbh", "gesmbh", "corp", "inc"];
        let newname = name.toLowerCase();
        newname = newname.replace(/[^\w\s]/gi, "");
        let nameArray = newname.split(" ");
        for (let companyName of companyNames) {
            let nameIndex = nameArray.indexOf(companyName);
            if (nameIndex >= 0) {
                nameArray.splice(nameIndex, 1);
            }
        }
        return nameArray.join(" ");
    }

    /**
     * compares 2 given values dynamically with given comparator
     * @param val1
     * @param comparator
     * @param val2
     * @returns {boolean}
     */
    public static compare(val1, comparator: string, val2): boolean {
        switch (comparator) {
            case "in":
                // do something
                break;
            case "between":
                // do something
                break;
            case "empty":
                return !val1;
            case "nempty":
                return !!val1;
            case "notnull":
                return val1 !== null;
            case "null":
                return val1 === null;
            case "contain":
                return !!val1 && (val1.indexOf(val2) !== -1);
            case "ncontain":
                return !val1 || val1.indexOf(val2) == -1;
            case "greaterequal":
                return (val1 >= val2);
            case "greater":
                return (val1 > val2);
            case "lessequal":
            case "lesserequal": // lesserequal is grammatically incorrect, we keep it for BWC in potential customizations. Please use lessequal.
                return (val1 <= val2);
            case "less":
            case "lesser": // lesser is grammatically incorrect, we keep it for BWC in potential customizations. Please use less.
                return (val1 < val2);
            case "unequal":
                return (val1 != val2);
            case "regex":
                let regex = new RegExp(val2);
                return regex.test(val1);
            case "notregex":
                let notregex = new RegExp(val2);
                return !notregex.test(val1);
            case "equal":
            default:
                return (val1 == val2);
        }
    }

    /**
     * converts a given string to a boolean, like it happens in php on boolean casts
     * feel free to add cases or regexp!
     * @param {string} str
     * @returns {boolean}
     */
    public static strtobool(str: string): boolean {
        if (typeof str != "string") {
            return false;
        }
        switch (str.toLowerCase().trim()) {
            case "false":
            case "no":
            case "0":
            case "":
                return false;
            default:
                return true;
        }
    }

    /**
     * uses strtotime to convert a date/time string to an moment object
     * @param   {string}    text    a date/time string.
     * @param   {number}    now     the timestamp which is used as a base for the calculation of relative dates.
     * @returns {moment}
     */
    public static strtomoment(text: string, now?: number) {
        return moment(modelutilities.strtotime(text, now), "X");
    }

    /**
     * converts any given string to a time, represented in a number of seconds!
     * every combination of notations are allowed as described here: http://php.net/manual/en/function.strtotime.php
     * source: http://locutus.io/php/datetime/strtotime/
     * @param {string}  text    a date/time string.
     * @param {number}  now     the timestamp which is used as a base for the calculation of relative dates.
     * @returns     {number}    a number of seconds (timestamp)
     */
    public static strtotime(text: string, now?: number) {
        let parsed;
        let match;
        let today;
        let year;
        let date;
        let days;
        let ranges;
        let len;
        let times;
        let regex;
        let i;
        let fail = false;
        if (!text) {
            return fail;
        }
        // Unecessary spaces
        text = text.replace(/^\s+|\s+$/g, "")
            .replace(/\s{2,}/g, " ")
            .replace(/[\t\r\n]/g, "")
            .toLowerCase();
        // in contrast to php, js Date.parse function interprets:
        // dates given as yyyy-mm-dd as in timezone: UTC,
        // dates with "." or "-" as MDY instead of DMY
        // dates with two-digit years differently
        // etc...etc...
        // ...therefore we manually parse lots of common date formats
        let pattern = new RegExp([
            "^(\\d{1,4})",
            "([\\-\\.\\/:])",
            "(\\d{1,2})",
            "([\\-\\.\\/:])",
            "(\\d{1,4})",
            "(?:\\s(\\d{1,2}):(\\d{2})?:?(\\d{2})?)?",
            "(?:\\s([A-Z]+)?)?$"
        ].join(""));
        match = text.match(pattern);
        if (match && match[2] === match[4]) {
            if (match[1] > 1901) {
                switch (match[2]) {
                    case "-":
                        // YYYY-M-D
                        if (match[3] > 12 || match[5] > 31) {
                            return fail;
                        }
                        return new Date(match[1], parseInt(match[3], 10) - 1, match[5],
                            match[6] || 0, match[7] || 0, match[8] || 0, match[9] || 0).getTime() / 1000;
                    case ".":
                        // YYYY.M.D is not parsed by strtotime()
                        return fail;
                    case "/":
                        // YYYY/M/D
                        if (match[3] > 12 || match[5] > 31) {
                            return fail;
                        }
                        return new Date(match[1], parseInt(match[3], 10) - 1, match[5],
                            match[6] || 0, match[7] || 0, match[8] || 0, match[9] || 0).getTime() / 1000;
                }
            } else if (match[5] > 1901) {
                switch (match[2]) {
                    case "-":
                        // D-M-YYYY
                        if (match[3] > 12 || match[1] > 31) {
                            return fail;
                        }
                        return new Date(match[5], parseInt(match[3], 10) - 1, match[1],
                            match[6] || 0, match[7] || 0, match[8] || 0, match[9] || 0).getTime() / 1000;
                    case ".":
                        // D.M.YYYY
                        if (match[3] > 12 || match[1] > 31) {
                            return fail;
                        }
                        return new Date(match[5], parseInt(match[3], 10) - 1, match[1],
                            match[6] || 0, match[7] || 0, match[8] || 0, match[9] || 0).getTime() / 1000;
                    case "/":
                        // M/D/YYYY
                        if (match[1] > 12 || match[3] > 31) {
                            return fail;
                        }
                        return new Date(match[5], parseInt(match[1], 10) - 1, match[3],
                            match[6] || 0, match[7] || 0, match[8] || 0, match[9] || 0).getTime() / 1000;
                }
            } else {
                switch (match[2]) {
                    case "-":
                        // YY-M-D
                        if (match[3] > 12 || match[5] > 31 || (match[1] < 70 && match[1] > 38)) {
                            return fail;
                        }
                        year = match[1] >= 0 && match[1] <= 38 ? +match[1] + 2000 : match[1];
                        return new Date(year, parseInt(match[3], 10) - 1, match[5],
                            match[6] || 0, match[7] || 0, match[8] || 0, match[9] || 0).getTime() / 1000;
                    case ".":
                        // D.M.YY or H.MM.SS
                        if (match[5] >= 70) {
                            // D.M.YY
                            if (match[3] > 12 || match[1] > 31) {
                                return fail;
                            }
                            return new Date(match[5], parseInt(match[3], 10) - 1, match[1],
                                match[6] || 0, match[7] || 0, match[8] || 0, match[9] || 0).getTime() / 1000;
                        }
                        if (match[5] < 60 && !match[6]) {
                            // H.MM.SS
                            if (match[1] > 23 || match[3] > 59) {
                                return fail;
                            }
                            today = new Date();
                            return new Date(today.getFullYear(), today.getMonth(), today.getDate(),
                                match[1] || 0, match[3] || 0, match[5] || 0, match[9] || 0).getTime() / 1000;
                        }
                        // invalid format, cannot be parsed
                        return fail;
                    case "/":
                        // M/D/YY
                        if (match[1] > 12 || match[3] > 31 || (match[5] < 70 && match[5] > 38)) {
                            return fail;
                        }
                        year = match[5] >= 0 && match[5] <= 38 ? +match[5] + 2000 : match[5];
                        return new Date(year, parseInt(match[1], 10) - 1, match[3],
                            match[6] || 0, match[7] || 0, match[8] || 0, match[9] || 0).getTime() / 1000;
                    case ":":
                        // HH:MM:SS
                        if (match[1] > 23 || match[3] > 59 || match[5] > 59) {
                            return fail;
                        }
                        today = new Date();
                        return new Date(today.getFullYear(), today.getMonth(), today.getDate(),
                            match[1] || 0, match[3] || 0, match[5] || 0).getTime() / 1000;
                }
            }
        }
        // other formats and "now" should be parsed by Date.parse()
        if (text === "now") {
            /* tslint:disable:no-bitwise */
            return now === null || isNaN(now)
                ? new Date().getTime() / 1000 | 0
                : now | 0;
            /* tslint:enable:no-bitwise */
        }
        if (!isNaN(parsed = Date.parse(text))) {
            /* tslint:disable:no-bitwise */
            return parsed / 1000 | 0;
            /* tslint:enable:no-bitwise */
        }
        // Browsers !== Chrome have problems parsing ISO 8601 date strings, as they do
        // not accept lower case characters, space, or shortened time zones.
        // Therefore, fix these problems and try again.
        // Examples:
        //   2015-04-15 20:33:59+02
        //   2015-04-15 20:33:59z
        //   2015-04-15t20:33:59+02:00
        pattern = new RegExp([
            "^([0-9]{4}-[0-9]{2}-[0-9]{2})",
            "[ t]",
            "([0-9]{2}:[0-9]{2}:[0-9]{2}(\\.[0-9]+)?)",
            "([\\+-][0-9]{2}(:[0-9]{2})?|z)"
        ].join(""));
        match = text.match(pattern);
        if (match) {
            // @todo: time zone information
            if (match[4] === "z") {
                match[4] = "Z";
            } else if (match[4].match(/^([+-][0-9]{2})$/)) {
                match[4] = match[4] + ":00";
            }
            if (!isNaN(parsed = Date.parse(match[1] + "T" + match[2] + match[4]))) {
                /* tslint:disable:no-bitwise */
                return parsed / 1000 | 0;
                /* tslint:enable:no-bitwise */
            }
        }
        date = now ? new Date(now * 1000) : new Date();
        days = {
            sun: 0,
            mon: 1,
            tue: 2,
            wed: 3,
            thu: 4,
            fri: 5,
            sat: 6
        };
        ranges = {
            yea: "FullYear",
            mon: "Month",
            day: "Date",
            hou: "Hours",
            min: "Minutes",
            sec: "Seconds"
        };

        function lastNext(type, range, modifier) {
            let diff;
            let day = days[range];
            if (typeof day !== "undefined") {
                diff = day - date.getDay();
                if (diff === 0) {
                    diff = 7 * modifier;
                } else if (diff > 0 && type === "last") {
                    diff -= 7;
                } else if (diff < 0 && type === "next") {
                    diff += 7;
                }
                date.setDate(date.getDate() + diff);
            }
        }

        function process(val) {
            // @todo: Reconcile this with regex using \s, taking into account
            // browser issues with split and regexes
            let splt = val.split(" ");
            let type = splt[0];
            let range = splt[1].substring(0, 3);
            let typeIsNumber = /\d+/.test(type);
            let ago = splt[2] === "ago";
            let num = (type === "last" ? -1 : 1) * (ago ? -1 : 1);
            if (typeIsNumber) {
                num *= parseInt(type, 10);
            }
            if (ranges.hasOwnProperty(range) && !splt[1].match(/^mon(day|\.)?$/i)) {
                return date["set" + ranges[range]](date["get" + ranges[range]]() + num);
            }
            if (range === "wee") {
                return date.setDate(date.getDate() + (num * 7));
            }
            if (type === "next" || type === "last") {
                lastNext(type, range, num);
            } else if (!typeIsNumber) {
                return false;
            }
            return true;
        }

        times = "(years?|months?|weeks?|days?|hours?|minutes?|min|seconds?|sec" +
            "|sunday|sun\\.?|monday|mon\\.?|tuesday|tue\\.?|wednesday|wed\\.?" +
            "|thursday|thu\\.?|friday|fri\\.?|saturday|sat\\.?)";
        regex = "([+-]?\\d+\\s" + times + "|" + "(last|next)\\s" + times + ")(\\sago)?";
        match = text.match(new RegExp(regex, "gi"));
        if (!match) {
            return fail;
        }
        for (i = 0, len = match.length; i < len; i++) {
            if (!process(match[i])) {
                return fail;
            }
        }
        return (date.getTime() / 1000);
    }

    /**
     * converts an array/object into a query string
     * source: http://locutus.io/php/url/http_build_query/
     * @param formdata is an array of parameters
     * @param numericPrefix
     * @param argSeparator is a string used to seperate the arguments, by default it is "&"
     * @returns {string}
     */
    public http_build_query(formdata, numericPrefix: string = "", argSeparator: string = "&"): string {
        // let urlencode = require("../url/urlencode");
        let value;
        let key;
        let tmp = [];
        let _httpBuildQueryHelper = (key, val, argSeparator) => {
            let k;
            let tmp = [];
            if (val === true) {
                val = "1";
            } else if (val === false) {
                val = "0";
            }
            if (val !== null) {
                if (typeof val === "object") {
                    for (let k in val) {
                        if (val[k] !== null) {
                            tmp.push(_httpBuildQueryHelper(key + "[" + k + "]", val[k], argSeparator));
                        }
                    }
                    return tmp.join(argSeparator);
                } else if (typeof val !== "function") {
                    return encodeURIComponent(key) + "=" + encodeURIComponent(val);
                } else {
                    throw new Error("There was an error processing for http_build_query().");
                }
            } else {
                return "";
            }
        };
        if (!argSeparator) {
            argSeparator = "&";
        }
        for (let key in formdata) {
            let value = formdata[key];
            if (numericPrefix && !isNaN(parseFloat(key))) {
                key = String(numericPrefix) + key;
            }
            let query = _httpBuildQueryHelper(key, value, argSeparator);
            if (query !== "") {
                tmp.push(query);
            }
        }
        return tmp.join(argSeparator);
    }

    public compileMathExpression(code) {
        // console.log("compiling: "+code+" ...");
        try {
            return this.mathcomp.do(code);
        } catch (e) {
            console.warn(e);
            return false;
        }
    }

    /**
     * If a user has changed his time zone, all the moment objects in all the models have to be adapted to the new time zone.
     * timezoneChanged() iterates over a model data object (and its sub data objects) to change the time zone of the moment objects.
     *
     * @param modelData The data object of the model.
     * @param timezone The time zone a string, for example 'Europe/Vienna'.
     */
    public timezoneChanged(modelData: object, timezone: string): void {
        for (let fieldname in modelData) {
            if (_.isObject(modelData[fieldname])) {
                if (modelData[fieldname] && modelData[fieldname]._isAMomentObject) {
                    if (modelData[fieldname]._isUTC) { // _isUTC seems to indicate that this is not a simple date but a datetime. Don´t touch a date field!
                        modelData[fieldname].tz(timezone);
                    }
                } else {
                    if (modelData[fieldname].beans && _.isObject(modelData[fieldname].beans)) {
                        for (let beanId in modelData[fieldname].beans) {
                            this.timezoneChanged(modelData[fieldname].beans[beanId], timezone);
                        }
                    }
                }
            }
        }
    }

    /**
     * black or white, whichever reads better on the given #rrggbb or #rgb background, white for any other css color
     * @param backgroundColor
     */
    public getReadableTextColor(backgroundColor: string): string {
        const hex = backgroundColor.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i)?.[1];
        if (!hex) return '#ffffff';

        const channels = (hex.length == 3 ? hex.split('').map(digit => digit + digit) : hex.match(/../g)).map(channel => parseInt(channel, 16));
        const luminance = (0.299 * channels[0] + 0.587 * channels[1] + 0.114 * channels[2]) / 255;

        return luminance > 0.6 ? '#000000' : '#ffffff';
    }
}
