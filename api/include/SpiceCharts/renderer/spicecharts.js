var __defProp = Object.defineProperty;
var __getOwnPropDesc = Object.getOwnPropertyDescriptor;
var __getOwnPropNames = Object.getOwnPropertyNames;
var __hasOwnProp = Object.prototype.hasOwnProperty;
var __export = (target, all) => {
  for (var name in all)
    __defProp(target, name, { get: all[name], enumerable: true });
};
var __copyProps = (to, from, except, desc) => {
  if (from && typeof from === "object" || typeof from === "function") {
    for (let key of __getOwnPropNames(from))
      if (!__hasOwnProp.call(to, key) && key !== except)
        __defProp(to, key, { get: () => from[key], enumerable: !(desc = __getOwnPropDesc(from, key)) || desc.enumerable });
  }
  return to;
};
var __toCommonJS = (mod) => __copyProps(__defProp({}, "__esModule", { value: true }), mod);

// src/include/spicecharts/spicechartrenderer.ts
var spicechartrenderer_exports = {};
__export(spicechartrenderer_exports, {
  SPICE_CHART_SVG: () => SPICE_CHART_SVG,
  SpiceChartSvgRenderer: () => SpiceChartSvgRenderer,
  renderSpiceChart: () => renderSpiceChart
});
module.exports = __toCommonJS(spicechartrenderer_exports);

// src/include/spicecharts/spicechartformat.ts
function formatSpiceNumber(value, decimals, groupSeparator, decimalSeparator) {
  const pattern = "\\d(?=(\\d{3})+" + (decimals > 0 ? "\\D" : "$") + ")";
  const fixed = value.toFixed(Math.max(0, Math.trunc(decimals)));
  return fixed.replace(".", decimalSeparator).replace(new RegExp(pattern, "g"), "$&" + groupSeparator);
}
function shortenSpiceNumber(value, format) {
  const units = [[1e9, "B"], [1e6, "M"], [1e4, "K"]];
  const unit = units.find(([threshold]) => Math.abs(value) > threshold);
  if (!unit) return {};
  const shortened = value / (unit[1] == "K" ? 1e3 : unit[0]);
  const decimals = Math.abs(shortened) > 100 ? 0 : Math.abs(shortened) > 10 ? 1 : 2;
  return { value: format(shortened, decimals), postfix: unit[1] };
}
var SpiceChartFormatter = class {
  /**
   * @param numberFormat the separators, decimals, postfixes and currency symbols the numbers are written with
   */
  constructor(numberFormat) {
    this.numberFormat = numberFormat;
  }
  /**
   * a value as written into a chart and its tooltip, with the currency symbol in front and the unit behind
   * @param value
   * @param precision the decimals, the default decimals of the format when undefined
   * @param currencyId the currency the value is in, none for a plain number
   * @param unit
   */
  formatValue(value, precision, currencyId, unit = "") {
    const symbol = currencyId ? this.numberFormat.currencySymbol(currencyId) : "";
    return `${symbol ? `${symbol} ` : ""}${this.formatNumber(value, precision ?? this.numberFormat.defaultPrecision)}${unit}`;
  }
  /**
   * a value shortened to thousands, millions or billions with the postfix of the format, the currency symbol in front and the unit behind; a value too small to shorten is written as formatValue writes it
   * @param value
   * @param precision the decimals of a value too small to shorten, the default decimals of the format when undefined
   * @param currencyId the currency the value is in, none for a plain number
   * @param unit
   */
  formatShortValue(value, precision, currencyId, unit = "") {
    const shortened = shortenSpiceNumber(value, (number, decimals) => this.formatNumber(number, decimals));
    if (!shortened.postfix) return this.formatValue(value, precision, currencyId, unit);
    const symbol = currencyId ? this.numberFormat.currencySymbol(currencyId) : "";
    return `${symbol ? `${symbol} ` : ""}${shortened.value} ${this.numberFormat.postfixes[shortened.postfix]}${unit}`;
  }
  /**
   * the label of a tick of a value axis, large values shortened to thousands, millions and billions, the others with the decimals the step of the scale needs
   * @param value
   * @param step
   */
  tickLabel(value, step) {
    const shortened = shortenSpiceNumber(value, (number, decimals) => this.formatNumber(number, decimals));
    if (shortened.postfix) return `${shortened.value} ${this.numberFormat.postfixes[shortened.postfix]}`;
    return this.formatNumber(value, Math.min(Math.max(Math.ceil(-Math.log10(step)), 0), 4));
  }
  /**
   * a number with the given decimals and the separators of the format
   * @param value
   * @param decimals
   */
  formatNumber(value, decimals) {
    return formatSpiceNumber(value, decimals, this.numberFormat.groupSeparator, this.numberFormat.decimalSeparator);
  }
};

// src/include/spicecharts/spicechartcolors.ts
var SPICE_CHART_DEFAULT_COLORS = [
  "#CA1B1F",
  "#FCB95B",
  "#95AEC5",
  "#7DC37D",
  "#0079BC",
  "#F88962",
  "#34BECD",
  "#6A4C93",
  "#A8C256",
  "#C9538F",
  "#2E8B7A",
  "#8C5E3C",
  "#5B5BA6",
  "#B39DDB",
  "#4F5D75"
];

// src/include/spicecharts/spicechartgeometry.ts
var SpiceChartGeometry = class {
  /**
   * the scale of a value axis from the lowest to the highest value, widened to steps of one, two or five times a power of ten and by one more step where a value would end right on the edge of the axis
   * @param lowest
   * @param highest
   * @param tickCount
   */
  niceScale(lowest, highest, tickCount) {
    const span = highest - lowest || Math.abs(highest) || 1;
    const magnitude = Math.pow(10, Math.floor(Math.log10(span / tickCount)));
    const normalized = span / tickCount / magnitude;
    const step = (normalized <= 1 ? 1 : normalized <= 2 ? 2 : normalized <= 5 ? 5 : 10) * magnitude;
    const touches = (edge, value) => Math.abs(edge - value) < step * 1e-9;
    let min = Math.floor(lowest / step) * step;
    let max = Math.ceil(highest / step) * step;
    if (highest > 0 && touches(max, highest)) max += step;
    if (lowest != 0 && touches(min, lowest)) min = lowest > 0 ? Math.max(0, min - step) : min - step;
    return { min, max, step };
  }
  /**
   * a cubic bezier path through all given points, the control points of every segment are derived from the neighbors of its ends
   * @param points
   * @param tension
   */
  splinePath(points, tension) {
    const segments = points.slice(1).map((point, index) => {
      const previous = points[index];
      const before = points[Math.max(index - 1, 0)];
      const after = points[Math.min(index + 2, points.length - 1)];
      const first = { x: previous.x + (point.x - before.x) / 6 * tension, y: previous.y + (point.y - before.y) / 6 * tension };
      const second = { x: point.x - (after.x - previous.x) / 6 * tension, y: point.y - (after.y - previous.y) / 6 * tension };
      return `C ${first.x.toFixed(2)} ${first.y.toFixed(2)} ${second.x.toFixed(2)} ${second.y.toFixed(2)} ${point.x.toFixed(2)} ${point.y.toFixed(2)}`;
    });
    return `M ${points[0].x.toFixed(2)} ${points[0].y.toFixed(2)} ${segments.join(" ")}`;
  }
  /**
   * a path through all given points, a spline when smooth is set and there are enough points to bend
   * @param points
   * @param smooth
   * @param tension
   */
  linePath(points, smooth, tension) {
    if (smooth && points.length > 2) return this.splinePath(points, tension);
    return points.map((point, index) => `${index == 0 ? "M" : "L"} ${point.x.toFixed(2)} ${point.y.toFixed(2)}`).join(" ");
  }
  /**
   * the center and the radius of a pie or doughnut in a box of the given size, a half circle open at the bottom sits in the middle of the box with its flat side down
   * @param size
   * @param margin
   * @param isHalf
   */
  circleFrame(size, margin, isHalf) {
    if (!isHalf) return { x: size.width / 2, y: size.height / 2, radius: Math.max(Math.min(size.width, size.height) / 2 - margin, 0) };
    const radius = Math.max(Math.min(size.width / 2 - margin, size.height - 2 * margin), 0);
    return { x: size.width / 2, y: (size.height + radius) / 2, radius };
  }
  /**
   * the path of a ring sector between two angles, measured clockwise from twelve o'clock, a full pie slice for an inner radius of zero, empty for a sector without an angle
   * @param center
   * @param radii
   * @param fromAngle
   * @param toAngle
   */
  sectorPath(center, radii, fromAngle, toAngle) {
    if (toAngle - fromAngle <= 0) return "";
    const endAngle = toAngle - fromAngle >= 360 ? fromAngle + 359.99 : toAngle;
    const largeArc = endAngle - fromAngle > 180 ? 1 : 0;
    const outerStart = this.pointOnCircle(center, radii.outer, fromAngle);
    const outerEnd = this.pointOnCircle(center, radii.outer, endAngle);
    const innerStart = this.pointOnCircle(center, radii.inner, fromAngle);
    const innerEnd = this.pointOnCircle(center, radii.inner, endAngle);
    return `M ${outerStart.x} ${outerStart.y} A ${radii.outer} ${radii.outer} 0 ${largeArc} 1 ${outerEnd.x} ${outerEnd.y} L ${innerEnd.x} ${innerEnd.y} A ${radii.inner} ${radii.inner} 0 ${largeArc} 0 ${innerStart.x} ${innerStart.y} Z`;
  }
  /**
   * the classes and the width laying out a chart and its legend for the given position of the legend
   * @param position
   * @param sideWidth
   */
  legendLayout(position, sideWidth) {
    switch (position) {
      case "right":
      case "left":
        return {
          containerClass: position == "right" ? "slds-grid" : "slds-grid slds-grid_reverse",
          legendClass: `slds-grid slds-grid_vertical slds-shrink-none slds-scrollable_y ${position == "right" ? "slds-p-left_x-small" : "slds-p-right_x-small"}`,
          justifyContent: "safe center",
          entryClass: "slds-m-bottom_xx-small",
          width: sideWidth
        };
      default:
        return {
          containerClass: position == "top" ? "slds-grid slds-grid_vertical-reverse" : "slds-grid slds-grid_vertical",
          legendClass: `slds-grid slds-wrap slds-shrink-none ${position == "top" ? "slds-p-bottom_x-small" : "slds-p-top_x-small"}`,
          justifyContent: "safe center",
          entryClass: "slds-m-right_small slds-m-bottom_xx-small",
          width: 100
        };
    }
  }
  /**
   * the color of a value written onto a shape of the given color: dark on a light hex color, white on any other, and the text color when it lies beside the shape
   * @param fill the color of the shape the text lies on, undefined for a text beside it
   */
  labelColor(fill) {
    if (fill === void 0) return "var(--slds-g-color-neutral-base-30, #444444)";
    const hex = /^#([0-9a-f]{6})$/i.exec(fill)?.[1];
    if (!hex) return "var(--slds-g-color-neutral-base-100, #ffffff)";
    const [red, green, blue] = [0, 2, 4].map((start) => parseInt(hex.substring(start, start + 2), 16));
    const brightness = (red * 299 + green * 587 + blue * 114) / 1e3;
    return brightness > 160 ? "var(--slds-g-color-neutral-base-10, #181818)" : "var(--slds-g-color-neutral-base-100, #ffffff)";
  }
  /**
   * the steps of a waterfall, every value running from the end of the one before: growing from zero up to the total, or falling from the total down to zero
   * @param values
   * @param isFalling
   */
  waterfallSteps(values, isFalling) {
    let total = isFalling ? values.reduce((sum, value) => sum + value, 0) : 0;
    return values.map((value) => {
      const from = total;
      total += isFalling ? -value : value;
      return { from, to: total };
    });
  }
  /**
   * a label shortened with an ellipsis to the given width, unchanged when it fits
   * @param label
   * @param width the space the label has
   * @param charWidth the average width of a character
   */
  fitLabel(label, width, charWidth) {
    const fitting = Math.max(Math.floor(width / charWidth), 1);
    return label.length <= fitting ? label : `${label.slice(0, Math.max(fitting - 1, 1)).trimEnd()}\u2026`;
  }
  /**
   * the point on a circle at the given angle, measured clockwise from twelve o'clock
   * @param center
   * @param radius
   * @param angle
   */
  pointAt(center, radius, angle) {
    const radians = angle * Math.PI / 180;
    return { x: center.x + radius * Math.sin(radians), y: center.y - radius * Math.cos(radians) };
  }
  /**
   * the point on a circle at the given angle with its coordinates rounded for a path
   * @param center
   * @param radius
   * @param angle
   */
  pointOnCircle(center, radius, angle) {
    const point = this.pointAt(center, radius, angle);
    return { x: point.x.toFixed(2), y: point.y.toFixed(2) };
  }
};

// src/include/spicecharts/spicechartonedimensional.ts
var SPICE_CHART_ONE_DIMENSIONAL = {
  /**
   * the space above the plot area
   */
  MARGIN_TOP: 12,
  /**
   * the space right of the plot area
   */
  MARGIN_RIGHT: 12,
  /**
   * the space below the plot area holding the labels of the horizontal axis
   */
  MARGIN_BOTTOM: 26,
  /**
   * the space left of the plot area holding the labels of the vertical axis
   */
  MARGIN_LEFT: 48,
  /**
   * the number of ticks on the value axis
   */
  TICK_COUNT: 4,
  /**
   * the font size of all labels
   */
  FONT_SIZE: 11,
  /**
   * the width one character of a label takes, used to reserve space for it
   */
  CHAR_WIDTH: 6,
  /**
   * the share of a band that stays empty between two bars
   */
  BAND_PADDING: 0.35,
  /**
   * the thickness of the line
   */
  LINE_WIDTH: 2,
  /**
   * the radius of the point rendered on the line for every value
   */
  POINT_RADIUS: 3,
  /**
   * the radius of the hole of a doughnut chart, as a share of the radius of the chart
   */
  DOUGHNUT_HOLE: 0.62,
  /**
   * the height of the tooltip
   */
  TOOLTIP_HEIGHT: 20,
  /**
   * how far the control points of a spline reach out towards the neighbors of a point
   */
  SPLINE_TENSION: 1,
  /**
   * the height the plot area keeps in a container that does not give it one
   */
  MIN_PLOT_HEIGHT: 120,
  /**
   * the share of the width a legend rendered on the right takes, fixed so that the chart next to it keeps its size no matter how long the labels are
   */
  LEGEND_WIDTH: 45,
  /**
   * the opacity the values that are not hovered are rendered with
   */
  HOVER_OPACITY: 0.65,
  /**
   * the smallest share of the whole a slice needs to have its value written into it
   */
  MIN_LABEL_SHARE: 0.04,
  /**
   * the gap between a bar or point and the value written next to it
   */
  LABEL_GAP: 4,
  /**
   * the length of the line leading from a slice out to its label before it bends towards the label
   */
  CONNECTOR_LENGTH: 12,
  /**
   * the space between the bend of a connector and its label
   */
  CONNECTOR_GAP: 14,
  /**
   * the share of the width the labels beside a circle may take at most on either side
   */
  MAX_SIDE_LABEL_SHARE: 0.3,
  /**
   * the opacity of the legend entry of a hidden value
   */
  HIDDEN_OPACITY: 0.4,
  /**
   * the opacity the values outside the selection are rendered with
   */
  UNSELECTED_OPACITY: 0.3,
  /**
   * the width of the outline a selected value is rendered with
   */
  SELECTED_STROKE_WIDTH: 3
};
function isCircularSpiceChart(chartType) {
  return ["Pie", "Doughnut", "Pie180", "Doughnut180"].includes(chartType);
}
var SpiceChartOneDimensionalLayout = class {
  /**
   * @param input what the chart is laid out from
   */
  constructor(input) {
    this.input = input;
    /**
     * the scale, line and ring geometry the spice charts share
     */
    this.geometry = new SpiceChartGeometry();
    /**
     * the values computed so far, every one is computed once per layout
     */
    this.cache = /* @__PURE__ */ new Map();
  }
  /**
   * true for the chart types drawn on a value and a category axis
   */
  get isCartesian() {
    return this.memo("isCartesian", () => ["Line", "Column", "Bar"].includes(this.input.chartType));
  }
  /**
   * true for the chart types drawn as a ring of slices
   */
  get isCircular() {
    return isCircularSpiceChart(this.input.chartType);
  }
  /**
   * true for the pie and doughnut drawn over a half circle open at the bottom
   */
  get isHalfCircle() {
    return this.memo("isHalfCircle", () => ["Pie180", "Doughnut180"].includes(this.input.chartType));
  }
  /**
   * true for the doughnuts, the pies with a hole
   */
  get hasHole() {
    return this.memo("hasHole", () => ["Doughnut", "Doughnut180"].includes(this.input.chartType));
  }
  /**
   * true while the whole chart grows out of the zero line, as it does when it is drawn for the first time or as another type
   */
  get growsFromZero() {
    return this.memo("growsFromZero", () => Object.keys(this.input.previousValues).length == 0);
  }
  /**
   * the viewbox of the svg, mapping one unit of the coordinate system to one pixel
   */
  get viewBox() {
    return this.memo("viewBox", () => `0 0 ${this.input.size.width} ${this.input.size.height}`);
  }
  /**
   * the area the values are drawn in, the labels of both axes are placed around it
   */
  get plot() {
    return this.memo("plot", () => {
      const left = this.input.chartType == "Bar" ? this.categoryAxisWidth : SPICE_CHART_ONE_DIMENSIONAL.MARGIN_LEFT;
      const top = SPICE_CHART_ONE_DIMENSIONAL.MARGIN_TOP + this.valueSpace.top;
      const right = SPICE_CHART_ONE_DIMENSIONAL.MARGIN_RIGHT + this.valueSpace.right;
      return {
        left,
        top,
        width: Math.max(this.input.size.width - left - right, 0),
        height: Math.max(this.input.size.height - top - SPICE_CHART_ONE_DIMENSIONAL.MARGIN_BOTTOM, 0)
      };
    });
  }
  /**
   * the space the values written next to the bars or above the columns and points need around the plot area
   */
  get valueSpace() {
    return this.memo("valueSpace", () => {
      if (!this.input.showValues || this.isCircular) return { top: 0, right: 0 };
      if (this.input.chartType != "Bar") return { top: SPICE_CHART_ONE_DIMENSIONAL.FONT_SIZE + SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP, right: 0 };
      const longest = this.input.items.reduce((length, item) => Math.max(length, this.labelValue(item.value).length), 0);
      return { top: 0, right: longest * SPICE_CHART_ONE_DIMENSIONAL.CHAR_WIDTH + SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP };
    });
  }
  /**
   * the space the category labels of a bar chart need on the left of the plot area
   */
  get categoryAxisWidth() {
    return this.memo("categoryAxisWidth", () => {
      const longestLabel = this.input.items.reduce((longest, item) => Math.max(longest, item.label?.length ?? 0), 0);
      return Math.min(Math.max(longestLabel * SPICE_CHART_ONE_DIMENSIONAL.CHAR_WIDTH + 12, SPICE_CHART_ONE_DIMENSIONAL.MARGIN_LEFT), this.input.size.width / 2);
    });
  }
  /**
   * true when every value is drawn from the end of the one before, only columns, bars and lines can be drawn as a waterfall
   */
  get isWaterfall() {
    return this.memo("isWaterfall", () => ["growing", "falling"].includes(this.input.waterfall) && ["Column", "Bar", "Line"].includes(this.input.chartType));
  }
  /**
   * the steps of a waterfall, every shown value running from the end of the one before, a hidden value adds nothing
   */
  get waterfallSteps() {
    return this.memo("waterfallSteps", () => this.geometry.waterfallSteps(
      this.input.items.map((item, index) => this.input.hiddenIndexes.includes(index) || !isFinite(item.value) ? 0 : item.value),
      this.input.waterfall == "falling"
    ));
  }
  /**
   * the scale of the value axis, rounded to steps that read well, bars are always scaled from zero on
   */
  get scale() {
    return this.memo("scale", () => {
      const values = this.isWaterfall ? this.waterfallSteps.flatMap((step) => this.input.chartType == "Line" ? [step.to] : [step.from, step.to]) : this.input.items.filter((item, index) => !this.input.hiddenIndexes.includes(index)).map((item) => item.value).filter((value) => isFinite(value));
      if (values.length == 0) return { min: 0, max: 1, step: 1 };
      const lowest = this.input.chartType == "Line" ? Math.min(...values) : Math.min(0, ...values);
      const highest = this.input.chartType == "Line" ? Math.max(...values) : Math.max(0, ...values);
      return this.geometry.niceScale(lowest, highest, SPICE_CHART_ONE_DIMENSIONAL.TICK_COUNT);
    });
  }
  /**
   * the ticks of the value axis with the position and the label they are rendered at
   */
  get valueTicks() {
    return this.memo("valueTicks", () => {
      const scale = this.scale;
      const ticks = [];
      for (let value = scale.min; value <= scale.max + scale.step / 2; value += scale.step) {
        ticks.push({ position: this.valueToPosition(value), label: this.input.formatter.tickLabel(value, scale.step) });
      }
      return ticks;
    });
  }
  /**
   * the labels of every category, shortened to the space of their category or, on bars, of the axis on the left
   */
  get categoryLabels() {
    return this.memo("categoryLabels", () => {
      const c = SPICE_CHART_ONE_DIMENSIONAL;
      const bands = this.bands;
      const width = this.input.chartType == "Bar" ? this.plot.left - 12 : this.plot.width / Math.max(bands.length, 1) - c.LABEL_GAP;
      return bands.map((band) => {
        const label = this.input.items[band.index].label ?? "";
        return { position: this.categoryPosition(band.index), label, text: this.geometry.fitLabel(label, width, c.CHAR_WIDTH) };
      });
    });
  }
  /**
   * the position and the size of the band every value is drawn in on the category axis
   */
  get bands() {
    return this.memo("bands", () => {
      const available = this.input.chartType == "Bar" ? this.plot.height : this.plot.width;
      const size = available / Math.max(this.input.items.length, 1);
      return this.input.items.map((item, index) => ({ index, start: index * size, center: index * size + size / 2, size }));
    });
  }
  /**
   * the points of the line chart in the coordinate system of the svg
   */
  get points() {
    return this.memo("points", () => {
      const plot = this.plot;
      return this.input.items.map((item, index) => ({
        index,
        x: plot.left + this.categoryPosition(index),
        y: plot.top + plot.height - this.valueToPosition(this.drawnValues[index])
      }));
    });
  }
  /**
   * the path of the line connecting all points, a spline through them when smooth is set
   */
  get linePath() {
    return this.memo("linePath", () => {
      return this.geometry.linePath(this.points, this.input.smooth, SPICE_CHART_ONE_DIMENSIONAL.SPLINE_TENSION);
    });
  }
  /**
   * the path of the area between the line and the baseline of the plot area
   */
  get areaPath() {
    return this.memo("areaPath", () => {
      const points = this.points;
      if (points.length < 2) return "";
      const baseline = (this.plot.top + this.plot.height).toFixed(2);
      return `${this.linePath} L ${points[points.length - 1].x.toFixed(2)} ${baseline} L ${points[0].x.toFixed(2)} ${baseline} Z`;
    });
  }
  /**
   * the values as they are currently drawn, growing from the zero line to their value while the chart animates in
   */
  get drawnValues() {
    return this.memo("drawnValues", () => {
      const zero = Math.min(Math.max(0, this.scale.min), this.scale.max);
      const progress = this.input.progress;
      const previous = this.input.previousValues;
      if (this.isWaterfall) return this.waterfallSteps.map((step) => step.to * progress);
      return this.input.items.map((item, index) => {
        const from = isFinite(previous[item.label]) ? previous[item.label] : zero;
        return from + (this.input.shownValues[index] - from) * progress;
      });
    });
  }
  /**
   * the distance of the zero line from the start of the value axis, pinned to the scale for a series that does not cross it
   */
  get zeroPosition() {
    return this.memo("zeroPosition", () => this.valueToPosition(Math.min(Math.max(0, this.scale.min), this.scale.max)));
  }
  /**
   * the rectangles of a column or bar chart in the coordinate system of the svg
   */
  get rectangles() {
    return this.memo("rectangles", () => {
      const plot = this.plot;
      const zero = this.zeroPosition;
      return this.bands.map((band) => {
        const thickness = band.size * (1 - SPICE_CHART_ONE_DIMENSIONAL.BAND_PADDING);
        const start = this.isWaterfall ? this.valueToPosition(this.waterfallSteps[band.index].from * this.input.progress) : zero;
        const length = Math.abs(this.valueToPosition(this.drawnValues[band.index]) - start);
        const offset = Math.min(this.valueToPosition(this.drawnValues[band.index]), start);
        return this.input.chartType == "Bar" ? { x: plot.left + offset, y: plot.top + band.start + band.size * SPICE_CHART_ONE_DIMENSIONAL.BAND_PADDING / 2, width: length, height: thickness, index: band.index, color: this.input.items[band.index].color } : { x: plot.left + band.start + band.size * SPICE_CHART_ONE_DIMENSIONAL.BAND_PADDING / 2, y: plot.top + plot.height - offset - length, width: thickness, height: length, index: band.index, color: this.input.items[band.index].color };
      });
    });
  }
  /**
   * the slices of a pie or doughnut chart, values of zero or less are left out
   */
  get slices() {
    return this.memo("slices", () => {
      const drawn = this.drawnValues.map((value) => Math.max(value, 0));
      const drawnTotal = drawn.reduce((sum, value) => sum + value, 0);
      const startSweep = this.input.startSweep ?? 1;
      const sweep = this.growsFromZero ? this.input.progress : startSweep + (1 - startSweep) * this.input.progress;
      const arc = this.isHalfCircle ? 180 : 360;
      const offset = this.isHalfCircle ? -90 : 0;
      let angle = 0;
      return this.input.items.map((item, index) => {
        const share = drawnTotal > 0 ? drawn[index] / drawnTotal : 0;
        const slice = { path: this.slicePath(offset + angle * sweep, offset + (angle + share * arc) * sweep), index, color: item.color, share: `${Math.round(share * 100)}%`, ratio: share, middle: offset + (angle + share * arc / 2) * sweep };
        angle += share * arc;
        return slice;
      }).filter((slice) => !!slice.path);
    });
  }
  /**
   * the values written into the chart when showValues is set: inside the slices, above the columns and points, beside the bars; hidden values, values of zero on bars and slices too small for their value are left out
   */
  get valueLabels() {
    return this.memo("valueLabels", () => {
      if (!this.input.showValues || this.input.hidesValues) return [];
      const shown = (index) => !this.input.hiddenIndexes.includes(index);
      const text = (index) => this.labelValue(this.input.items[index].value);
      if (this.isCircular) {
        const circle = this.circle;
        const radius = this.hasHole ? circle.radius * (1 + SPICE_CHART_ONE_DIMENSIONAL.DOUGHNUT_HOLE) / 2 : circle.radius * 0.62;
        return this.slices.filter((slice) => shown(slice.index) && slice.ratio >= SPICE_CHART_ONE_DIMENSIONAL.MIN_LABEL_SHARE).map((slice) => ({ ...this.geometry.pointAt(circle, radius, slice.middle), text: text(slice.index), anchor: "middle", color: this.geometry.labelColor(slice.color) }));
      }
      if (this.input.chartType == "Line") {
        return this.points.filter((point) => shown(point.index)).map((point) => ({ x: point.x, y: point.y - SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP - SPICE_CHART_ONE_DIMENSIONAL.FONT_SIZE / 2, text: this.isWaterfall ? this.labelValue(this.waterfallSteps[point.index].to) : text(point.index), anchor: "middle", color: this.geometry.labelColor() }));
      }
      return this.rectangles.filter((rectangle) => shown(rectangle.index) && this.input.items[rectangle.index].value != 0).map((rectangle) => {
        const isNegative = this.input.items[rectangle.index].value < 0;
        return this.input.chartType == "Bar" ? { x: isNegative ? rectangle.x - SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP : rectangle.x + rectangle.width + SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP, y: rectangle.y + rectangle.height / 2, text: text(rectangle.index), anchor: isNegative ? "end" : "start", color: this.geometry.labelColor() } : { x: rectangle.x + rectangle.width / 2, y: isNegative ? rectangle.y + rectangle.height + SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP + SPICE_CHART_ONE_DIMENSIONAL.FONT_SIZE / 2 : rectangle.y - SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP - SPICE_CHART_ONE_DIMENSIONAL.FONT_SIZE / 2, text: text(rectangle.index), anchor: "middle", color: this.geometry.labelColor() };
      });
    });
  }
  /**
   * true when the slices of a pie or doughnut carry their name and share outside the circle
   */
  get hasOutsideLabels() {
    return this.memo("hasOutsideLabels", () => !!this.input.outsideLabels && this.isCircular);
  }
  /**
   * the width of the column of labels beside the circle, as wide as the longest label but at most a share of the chart
   */
  get sideLabelWidth() {
    return this.memo("sideLabelWidth", () => {
      const longest = this.input.items.reduce((length, item, index) => Math.max(length, this.sliceLabelText(index).length), 0);
      return Math.min(longest * SPICE_CHART_ONE_DIMENSIONAL.CHAR_WIDTH, this.input.size.width * SPICE_CHART_ONE_DIMENSIONAL.MAX_SIDE_LABEL_SHARE);
    });
  }
  /**
   * the name and share of every shown slice written beside the circle once it is drawn, connected to its slice, the labels of a side moved apart so they do not overlap
   */
  get sliceLabels() {
    return this.memo("sliceLabels", () => {
      if (!this.hasOutsideLabels || this.input.progress < 1) return [];
      const c = SPICE_CHART_ONE_DIMENSIONAL;
      const circle = this.circle;
      const entries = this.slices.filter((slice) => !this.input.hiddenIndexes.includes(slice.index) && slice.ratio > 0).map((slice) => {
        const edge = this.geometry.pointAt(circle, circle.radius, slice.middle);
        const bend = this.geometry.pointAt(circle, circle.radius + c.CONNECTOR_LENGTH, slice.middle);
        return { slice, edge, bend, y: bend.y, isRight: bend.x >= circle.x };
      });
      return [true, false].flatMap((isRight) => this.spreadLabels(entries.filter((entry) => entry.isRight == isRight)).map((entry) => {
        const x = isRight ? circle.x + circle.radius + c.CONNECTOR_LENGTH + c.CONNECTOR_GAP : circle.x - circle.radius - c.CONNECTOR_LENGTH - c.CONNECTOR_GAP;
        const end = isRight ? x - c.LABEL_GAP : x + c.LABEL_GAP;
        const label = this.sliceLabelText(entry.slice.index);
        return {
          index: entry.slice.index,
          x,
          y: entry.y,
          label,
          text: this.geometry.fitLabel(label, this.sideLabelWidth, c.CHAR_WIDTH),
          anchor: isRight ? "start" : "end",
          connector: `M ${entry.edge.x.toFixed(2)} ${entry.edge.y.toFixed(2)} L ${entry.bend.x.toFixed(2)} ${entry.bend.y.toFixed(2)} L ${end.toFixed(2)} ${entry.y.toFixed(2)}`,
          color: entry.slice.color
        };
      }));
    });
  }
  /**
   * the name of a slice with its share of the shown total, written beside the circle
   * @param index
   */
  sliceLabelText(index) {
    const shown = this.input.items.map((item, itemIndex) => this.input.hiddenIndexes.includes(itemIndex) ? 0 : Math.max(item.value, 0));
    const total = shown.reduce((sum, value) => sum + value, 0);
    const share = total > 0 ? shown[index] / total * 100 : 0;
    return `${this.input.items[index].label ?? ""} ${this.input.formatter.formatValue(share, 1)} %`;
  }
  /**
   * moves the labels of one side of the circle apart from top to bottom so they keep a line between each other and inside the chart
   * @param entries the labels of the side with the height they would be written at
   */
  spreadLabels(entries) {
    const lineHeight = SPICE_CHART_ONE_DIMENSIONAL.FONT_SIZE + 3;
    const top = lineHeight / 2;
    const bottom = this.input.size.height - lineHeight / 2;
    const sorted = [...entries].sort((one, other) => one.y - other.y);
    sorted.forEach((entry, index) => entry.y = Math.max(entry.y, top, index > 0 ? sorted[index - 1].y + lineHeight : top));
    for (let index = sorted.length - 1; index >= 0; index--) {
      sorted[index].y = Math.min(sorted[index].y, index < sorted.length - 1 ? sorted[index + 1].y - lineHeight : bottom);
    }
    return sorted;
  }
  /**
   * the center and the radius of a pie or doughnut chart
   */
  get circle() {
    return this.memo("circle", () => {
      const c = SPICE_CHART_ONE_DIMENSIONAL;
      if (!this.hasOutsideLabels) return this.geometry.circleFrame(this.input.size, c.MARGIN_TOP, this.isHalfCircle);
      const side = this.sideLabelWidth + c.CONNECTOR_LENGTH + c.CONNECTOR_GAP;
      const frame = this.geometry.circleFrame({ width: Math.max(this.input.size.width - 2 * side, 0), height: this.input.size.height }, c.MARGIN_TOP + c.CONNECTOR_LENGTH, this.isHalfCircle);
      return { ...frame, x: frame.x + side };
    });
  }
  /**
   * the value as spice displays numbers, with its currency and unit, as rendered in tooltips, legends and value labels
   * @param value
   */
  formatValue(value) {
    return this.input.formatter.formatValue(value, this.input.precision, this.input.currencyId, this.input.unit);
  }
  /**
   * the value as written into the chart, shortened to thousands, millions and billions when the chart is set to
   * @param value
   */
  labelValue(value) {
    return this.input.shortValues ? this.input.formatter.formatShortValue(value, this.input.precision, this.input.currencyId, this.input.unit) : this.formatValue(value);
  }
  /**
   * the position of the value with the given index on the category axis, measured from the start of the plot area
   * @param index
   */
  categoryPosition(index) {
    if (this.input.chartType != "Line") return this.bands[index].center;
    return this.input.items.length > 1 ? index * this.plot.width / (this.input.items.length - 1) : this.plot.width / 2;
  }
  /**
   * the distance of the given value from the zero line of the value axis, in pixels
   * @param value
   */
  valueToPosition(value) {
    const scale = this.scale;
    const available = this.input.chartType == "Bar" ? this.plot.width : this.plot.height;
    const span = scale.max - scale.min;
    return span > 0 ? (value - scale.min) / span * available : 0;
  }
  /**
   * the path of the slice of a pie or doughnut chart between the two given angles, empty for a slice without an angle
   * @param fromAngle
   * @param toAngle
   */
  slicePath(fromAngle, toAngle) {
    const circle = this.circle;
    const hole = this.hasHole ? circle.radius * SPICE_CHART_ONE_DIMENSIONAL.DOUGHNUT_HOLE : 0;
    return this.geometry.sectorPath(circle, { outer: circle.radius, inner: hole }, fromAngle, toAngle);
  }
  /**
   * returns the value computed for the given key, computing it on first use
   * @param key
   * @param compute
   */
  memo(key, compute) {
    if (!this.cache.has(key)) this.cache.set(key, compute());
    return this.cache.get(key);
  }
};

// src/include/spicecharts/spicechartmultidimensional.ts
var SPICE_CHART_MULTI_DIMENSIONAL = {
  /**
   * the space above the plot area
   */
  MARGIN_TOP: 12,
  /**
   * the space right of the plot area
   */
  MARGIN_RIGHT: 12,
  /**
   * the space below the plot area holding the labels of the horizontal axis
   */
  MARGIN_BOTTOM: 26,
  /**
   * the space left of the plot area holding the labels of the vertical axis
   */
  MARGIN_LEFT: 48,
  /**
   * the number of ticks on the value axis
   */
  TICK_COUNT: 4,
  /**
   * the font size of all labels
   */
  FONT_SIZE: 11,
  /**
   * the width one character of a label takes, used to reserve space for it
   */
  CHAR_WIDTH: 6,
  /**
   * the share of a category band that stays empty between two categories
   */
  BAND_PADDING: 0.25,
  /**
   * the thickness of the lines
   */
  LINE_WIDTH: 2,
  /**
   * the radius of the point rendered on a line for every value
   */
  POINT_RADIUS: 3,
  /**
   * the opacity of the area below a line
   */
  AREA_OPACITY: 0.25,
  /**
   * the share of the radius the innermost ring of a doughnut leaves empty
   */
  DOUGHNUT_HOLE: 0.35,
  /**
   * the gap between two rings of a doughnut
   */
  RING_GAP: 3,
  /**
   * the height of the tooltip
   */
  TOOLTIP_HEIGHT: 20,
  /**
   * how far the control points of a spline reach out towards the neighbors of a point
   */
  SPLINE_TENSION: 1,
  /**
   * the height the plot area keeps in a container that does not give it one
   */
  MIN_PLOT_HEIGHT: 120,
  /**
   * the share of the width a legend rendered on the right takes
   */
  LEGEND_WIDTH: 30,
  /**
   * the opacity the series that are not hovered are rendered with
   */
  HOVER_OPACITY: 0.4,
  /**
   * the smallest share of its ring a doughnut slice needs to have its value written into it
   */
  MIN_LABEL_SHARE: 0.04,
  /**
   * the gap between a bar or point and the value written next to it
   */
  LABEL_GAP: 4,
  /**
   * the opacity of the legend entry of a hidden series
   */
  HIDDEN_OPACITY: 0.4
};
var SpiceChartMultiDimensionalLayout = class _SpiceChartMultiDimensionalLayout {
  /**
   * @param input the series, settings, size and animation progress the chart is laid out for
   */
  constructor(input) {
    this.input = input;
    /**
     * the scale, line and ring geometry the spice charts share
     */
    this.geometry = new SpiceChartGeometry();
    /**
     * the values computed so far, every one is computed once per layout
     */
    this.cache = /* @__PURE__ */ new Map();
  }
  /**
   * true when there is at least one category and one series to render
   */
  get hasData() {
    return this.memo("hasData", () => this.input.categories.length > 0 && this.input.series.length > 0);
  }
  /**
   * true when the categories run down the vertical axis
   */
  get isHorizontal() {
    return this.memo("isHorizontal", () => this.input.chartType == "Bar");
  }
  /**
   * how every series is drawn: its plot type, the chart type unless the series brings its own, its axis and the stack it is stacked in; a horizontal bar chart and a doughnut draw all series alike on one axis
   */
  get seriesPlots() {
    return this.memo("seriesPlots", () => {
      const chartType = this.input.chartType;
      const isRound = chartType == "Doughnut" || chartType == "Doughnut180";
      const chartPlotType = chartType == "Bar" || isRound ? "Column" : chartType;
      const canCombine = chartType != "Bar" && !isRound;
      return this.input.cols.map((col) => {
        const plotType = canCombine && col.plotType || chartPlotType;
        const axis = canCombine && col.axis == "secondary" ? "secondary" : "primary";
        const isBar = plotType == "Column";
        return { plotType, axis, isBar, isArea: ["Area", "AreaSpline", "SteppedArea"].includes(plotType), isSmooth: ["Spline", "AreaSpline"].includes(plotType), stack: `${isBar ? "bar" : "line"}|${axis}` };
      });
    });
  }
  /**
   * true when at least one series is drawn as bars, the lines then run through the middle of the category bands
   */
  get hasBars() {
    return this.memo("hasBars", () => this.seriesPlots.some((plot) => plot.isBar));
  }
  /**
   * true when a shown series is scaled on the secondary axis, which is then drawn on the right
   */
  get hasSecondaryAxis() {
    return this.memo("hasSecondaryAxis", () => this.seriesPlots.some((plot, index) => plot.axis == "secondary" && !this.input.hiddenSeries.includes(index)));
  }
  /**
   * true when the categories are drawn as rings of a doughnut, each split into the values of the series
   */
  get isDoughnut() {
    return this.memo("isDoughnut", () => this.input.chartType == "Doughnut" || this.input.chartType == "Doughnut180");
  }
  /**
   * true for the doughnut drawn over a half circle open at the bottom
   */
  get isHalfCircle() {
    return this.memo("isHalfCircle", () => this.input.chartType == "Doughnut180");
  }
  /**
   * true when the categories are drawn around a circle and the values as its radius
   */
  get isPolar() {
    return this.memo("isPolar", () => this.input.polar && !this.isHorizontal && !this.isDoughnut);
  }
  /**
   * the center and the radius of a polar chart, leaving room for the category labels around it
   */
  get polarFrame() {
    return this.memo("polarFrame", () => this.geometry.circleFrame(this.input.size, SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_TOP + 2 * SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE, false));
  }
  /**
   * the grid of a polar chart: a circle with its label for every tick of the primary axis and a spoke with its label for every category
   */
  get polarGrid() {
    return this.memo("polarGrid", () => {
      if (!this.isPolar) return { circles: [], spokes: [] };
      const frame = this.polarFrame;
      const circles = this.tickValues("primary").map((tick) => {
        const radius = this.valueRatio(tick.value, "primary") * frame.radius;
        return { radius, label: tick.label, y: frame.y - radius };
      });
      const spokes = this.input.categories.map((label, category) => {
        const angle = this.categoryAngle(category);
        const end = this.geometry.pointAt(frame, frame.radius, angle);
        const labelPoint = this.geometry.pointAt(frame, frame.radius + SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE, angle);
        const side = Math.sin(angle * Math.PI / 180);
        return { ...end, labelX: labelPoint.x, labelY: labelPoint.y, anchor: side > 0.1 ? "start" : side < -0.1 ? "end" : "middle", label };
      });
      return { circles, spokes };
    });
  }
  /**
   * true when the values of a category are stacked onto each other, as they are or as their share in percent
   */
  get isStacked() {
    return this.memo("isStacked", () => ["stacked", "percent"].includes(this.input.stacking));
  }
  /**
   * true when every value is drawn from the end of the one before, only side by side columns, bars and lines can be drawn as a waterfall
   */
  get isWaterfall() {
    return this.memo("isWaterfall", () => ["growing", "falling"].includes(this.input.waterfall) && !this.isStacked && !this.isPolar && !this.isDoughnut);
  }
  /**
   * true when the value axis is scaled logarithmically
   */
  get isLogarithmic() {
    return this.memo("isLogarithmic", () => this.input.logarithmic && !this.isDoughnut && this.input.stacking != "percent");
  }
  /**
   * the viewbox of the svg, mapping one unit of the coordinate system to one pixel
   */
  get viewBox() {
    return this.memo("viewBox", () => `0 0 ${this.input.size.width} ${this.input.size.height}`);
  }
  /**
   * the total of the shown values of every category per stack, ignoring their sign, the base of the shares a 100 percent stacking draws
   */
  get stackTotals() {
    return this.memo("stackTotals", () => {
      const totals = {};
      this.seriesPlots.forEach((plot, index) => {
        totals[plot.stack] ??= this.input.categories.map(() => 0);
        totals[plot.stack] = totals[plot.stack].map((total, category) => total + Math.abs(this.shownValue(index, category)));
      });
      return totals;
    });
  }
  /**
   * the start and the end of every value on the value axis, by series and category, stacked onto the values of the series before when the chart is stacked
   */
  get segments() {
    return this.memo("segments", () => {
      const sums = {};
      const totals = this.stackTotals;
      return this.input.series.map((series, index) => {
        if (this.isWaterfall) return this.waterfallSegments(index);
        const stack = this.seriesPlots[index].stack;
        sums[stack] ??= { positive: this.input.categories.map(() => 0), negative: this.input.categories.map(() => 0) };
        return series.values.map((rawValue, category) => {
          const seriesValue = this.shownValue(index, category);
          const total = totals[stack][category];
          const value = this.input.stacking == "percent" ? total > 0 ? seriesValue / total * 100 : 0 : seriesValue;
          if (!this.isStacked) return { from: 0, to: value };
          const side = value < 0 ? sums[stack].negative : sums[stack].positive;
          const segment = { from: side[category], to: side[category] + value };
          side[category] += value;
          return segment;
        });
      });
    });
  }
  /**
   * the scales of both value axes, each fitted to the shown series scaled on it
   */
  get scales() {
    return this.memo("scales", () => ({ primary: this.scaleFor("primary"), secondary: this.scaleFor("secondary") }));
  }
  /**
   * the scale of the primary value axis
   */
  get scale() {
    return this.memo("scale", () => this.scales.primary);
  }
  /**
   * the area the values are drawn in, the labels of both axes are placed around it
   */
  get plot() {
    return this.memo("plot", () => {
      const left = this.isHorizontal ? this.categoryAxisWidth : this.axisLabelWidth("primary");
      const right = SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_RIGHT + this.valueSpace.right + (this.hasSecondaryAxis ? this.axisLabelWidth("secondary") : 0);
      return {
        left,
        top: SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_TOP + this.valueSpace.top,
        width: Math.max(this.input.size.width - left - right, 0),
        height: Math.max(this.input.size.height - SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_TOP - this.valueSpace.top - SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_BOTTOM, 0)
      };
    });
  }
  /**
   * the space the values written beside the bars or above the columns and points need around the plot area, stacked values are written inside
   */
  get valueSpace() {
    return this.memo("valueSpace", () => {
      const hasOutsideValues = !this.isStacked || this.seriesPlots.some((plot) => !plot.isBar);
      if (!this.input.showValues || this.isDoughnut || this.isPolar || !hasOutsideValues) return { top: 0, right: 0 };
      if (!this.isHorizontal) return { top: SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE + SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP, right: 0 };
      const longest = this.input.series.reduce((length, series, index) => Math.max(length, ...series.values.map((value) => this.labelValue(value, index).length)), 0);
      return { top: 0, right: longest * SPICE_CHART_MULTI_DIMENSIONAL.CHAR_WIDTH + SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP };
    });
  }
  /**
   * the space the category labels of a bar chart need on the left of the plot area
   */
  get categoryAxisWidth() {
    return this.memo("categoryAxisWidth", () => {
      const longestLabel = this.input.categories.reduce((longest, label) => Math.max(longest, label.length), 0);
      return Math.min(Math.max(longestLabel * SPICE_CHART_MULTI_DIMENSIONAL.CHAR_WIDTH + 12, SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_LEFT), this.input.size.width / 2);
    });
  }
  /**
   * the ticks of the primary value axis with the position and the label they are rendered at
   */
  get valueTicks() {
    return this.memo("valueTicks", () => this.ticksFor("primary"));
  }
  /**
   * the ticks of the secondary value axis drawn on the right, none while no shown series is scaled on it
   */
  get secondaryTicks() {
    return this.memo("secondaryTicks", () => this.hasSecondaryAxis ? this.ticksFor("secondary") : []);
  }
  /**
   * the position and the size of the band every category is drawn in on the category axis
   */
  get bands() {
    return this.memo("bands", () => {
      const available = this.isHorizontal ? this.plot.height : this.plot.width;
      const unit = available / Math.max(this.totalCategoryWeight, 1e-6);
      let start = 0;
      return this.input.categories.map((label, index) => {
        const size = this.categoryWeight(index) * unit;
        const band = { start, center: start + size / 2, size };
        start += size;
        return band;
      });
    });
  }
  /**
   * the labels of every category, shortened to the space of their category or, on horizontal bars, of the axis on the left
   */
  get categoryLabels() {
    return this.memo("categoryLabels", () => {
      const c = SPICE_CHART_MULTI_DIMENSIONAL;
      const width = this.isHorizontal ? this.plot.left - 12 : this.plot.width / Math.max(this.input.categories.length, 1) - c.LABEL_GAP;
      return this.input.categories.map((label, index) => ({ position: this.categoryPosition(index), label, text: this.geometry.fitLabel(label, width, c.CHAR_WIDTH) }));
    });
  }
  /**
   * the distance of the zero line from the start of the value axis, pinned to the scale for values that do not cross it
   */
  get zeroPosition() {
    return this.memo("zeroPosition", () => this.valueToPosition(Math.min(Math.max(0, this.scale.min), this.scale.max)));
  }
  /**
   * the rectangles of a column or bar chart in the coordinate system of the svg, side by side in a category or stacked onto each other
   */
  get rectangles() {
    return this.memo("rectangles", () => {
      if (this.isDoughnut || this.isPolar) return [];
      const plot = this.plot;
      const plots = this.seriesPlots;
      const isSideBySide = this.input.stacking == "none";
      const shown = this.input.series.map((series, index) => index).filter((index) => plots[index].isBar && !this.input.hiddenSeries.includes(index));
      const slots = [...new Set(shown.map((index) => isSideBySide ? String(index) : plots[index].stack))];
      return shown.flatMap((seriesIndex) => this.bands.map((band, category) => {
        const series = this.input.series[seriesIndex];
        const thickness = band.size * (1 - SPICE_CHART_MULTI_DIMENSIONAL.BAND_PADDING);
        const slotSize = thickness / slots.length;
        const slotStart = band.start + band.size * SPICE_CHART_MULTI_DIMENSIONAL.BAND_PADDING / 2 + slots.indexOf(isSideBySide ? String(seriesIndex) : plots[seriesIndex].stack) * slotSize;
        const segment = this.drawnSegment(seriesIndex, category);
        const low = this.valueToPosition(Math.min(segment.from, segment.to), plots[seriesIndex].axis);
        const high = this.valueToPosition(Math.max(segment.from, segment.to), plots[seriesIndex].axis);
        return this.isHorizontal ? { x: plot.left + low, y: plot.top + slotStart, width: high - low, height: slotSize, series: seriesIndex, category, color: series.color } : { x: plot.left + slotStart, y: plot.top + plot.height - high, width: slotSize, height: high - low, series: seriesIndex, category, color: series.color };
      }));
    });
  }
  /**
   * the series drawn as lines with their points and the area below them, the area of a stacked series ends at the series below it
   */
  get lines() {
    return this.memo("lines", () => {
      if (this.isDoughnut) return [];
      const plots = this.seriesPlots;
      return this.input.series.map((series, seriesIndex) => ({ series, seriesIndex, plot: plots[seriesIndex] })).filter((entry) => !entry.plot.isBar && !this.input.hiddenSeries.includes(entry.seriesIndex)).map(({ series, seriesIndex, plot }) => {
        const scale = this.scales[plot.axis];
        const zero = scale.min > 0 ? scale.min : Math.min(0, scale.max);
        const isStepped = plot.plotType == "SteppedArea";
        const segments = this.input.categories.map((label, category) => this.drawnSegment(seriesIndex, category));
        const upper = this.linePoints(segments.map((segment) => segment.to), isStepped, plot.axis);
        const lower = this.linePoints(segments.map((segment) => this.isStacked ? segment.from : zero), isStepped, plot.axis).reverse();
        if (this.isPolar) return this.polarLine(series.color, seriesIndex, segments, plot);
        const line = this.geometry.linePath(upper, plot.isSmooth, SPICE_CHART_MULTI_DIMENSIONAL.SPLINE_TENSION);
        return {
          line,
          area: plot.isArea ? `${line} ${this.geometry.linePath(lower, plot.isSmooth, SPICE_CHART_MULTI_DIMENSIONAL.SPLINE_TENSION).replace(/^M/, "L")} Z` : "",
          color: series.color,
          series: seriesIndex,
          points: segments.map((segment, category) => ({ x: this.plot.left + this.categoryPosition(category), y: this.valueToY(segment.to, plot.axis), category }))
        };
      });
    });
  }
  /**
   * the bars and lines of the series as layers in the order of their definition, the first series in front: the layers are drawn from the last series to the first
   */
  get layers() {
    return this.memo("layers", () => {
      const rectangles = this.rectangles;
      const lines = this.lines;
      const wedges = this.wedges;
      return this.input.series.map((series, index) => ({
        series: index,
        rectangles: rectangles.filter((rectangle) => rectangle.series == index),
        line: lines.find((line) => line.series == index),
        wedges: wedges.filter((wedge) => wedge.series == index)
      })).filter((layer) => layer.rectangles.length > 0 || layer.wedges.length > 0 || !!layer.line).reverse();
    });
  }
  /**
   * the bars of a polar chart as wedges reaching out from the center, side by side or stacked in the angle of their category like the bars
   */
  get wedges() {
    return this.memo("wedges", () => {
      if (!this.isPolar) return [];
      const frame = this.polarFrame;
      const plots = this.seriesPlots;
      const isSideBySide = this.input.stacking == "none";
      const shown = this.input.series.map((series, index) => index).filter((index) => plots[index].isBar && !this.input.hiddenSeries.includes(index));
      const slots = [...new Set(shown.map((index) => isSideBySide ? String(index) : plots[index].stack))];
      const band = 360 / Math.max(this.input.categories.length, 1);
      return shown.flatMap((seriesIndex) => this.input.categories.map((label, category) => {
        const width = band * (1 - SPICE_CHART_MULTI_DIMENSIONAL.BAND_PADDING) / slots.length;
        const start = this.categoryAngle(category) - band * (1 - SPICE_CHART_MULTI_DIMENSIONAL.BAND_PADDING) / 2 + slots.indexOf(isSideBySide ? String(seriesIndex) : plots[seriesIndex].stack) * width;
        const segment = this.drawnSegment(seriesIndex, category);
        const inner = this.valueRatio(Math.min(segment.from, segment.to), plots[seriesIndex].axis) * frame.radius;
        const outer = this.valueRatio(Math.max(segment.from, segment.to), plots[seriesIndex].axis) * frame.radius;
        const middle = start + width / 2;
        return {
          path: this.geometry.sectorPath(frame, { outer, inner }, start, start + width),
          series: seriesIndex,
          category,
          color: this.input.series[seriesIndex].color,
          outside: this.geometry.pointAt(frame, outer + SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP + SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE / 2, middle),
          inside: this.geometry.pointAt(frame, (inner + outer) / 2, middle),
          thickness: outer - inner
        };
      })).filter((wedge) => !!wedge.path);
    });
  }
  /**
   * the center of a doughnut and the inner and outer radius of every ring, the first category outermost
   */
  get rings() {
    return this.memo("rings", () => {
      const frame = this.geometry.circleFrame(this.input.size, SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_TOP, this.isHalfCircle);
      const center = { x: frame.x, y: frame.y };
      const outer = frame.radius;
      const count = Math.max(this.totalCategoryWeight, 1e-6);
      const width = Math.max((outer * (1 - SPICE_CHART_MULTI_DIMENSIONAL.DOUGHNUT_HOLE) - Math.max(count - 1, 0) * SPICE_CHART_MULTI_DIMENSIONAL.RING_GAP) / count, 1);
      let ringOuter = outer;
      return {
        center,
        // a ring takes the space of its weight, one shrinking away to nothing gives its space to the others
        radii: this.input.categories.map((label, index) => {
          const weight = this.categoryWeight(index);
          const radii = { outer: ringOuter, inner: Math.max(ringOuter - width * weight, 0) };
          ringOuter -= (width + SPICE_CHART_MULTI_DIMENSIONAL.RING_GAP) * weight;
          return radii;
        })
      };
    });
  }
  /**
   * the slices of the doughnut rings, one ring per category split into the values of the series, values of zero or less are left out
   */
  get sectors() {
    return this.memo("sectors", () => {
      if (!this.isDoughnut) return [];
      const rings = this.rings;
      const sweep = this.growth;
      const arc = this.isHalfCircle ? 180 : 360;
      const offset = this.isHalfCircle ? -90 : 0;
      return this.input.categories.flatMap((label, category) => {
        const values = this.input.series.map((series, index) => Math.max(this.shownValue(index, category), 0));
        const total = values.reduce((sum, value) => sum + value, 0);
        let angle = 0;
        return values.map((value, seriesIndex) => {
          const share = total > 0 ? value / total * arc : 0;
          const path = this.geometry.sectorPath(rings.center, rings.radii[category], offset + angle * sweep, offset + (angle + share) * sweep);
          angle += share;
          return { path, series: seriesIndex, category, color: this.input.series[seriesIndex].color, ratio: share / arc, middle: offset + (angle - share / 2) * sweep };
        }).filter((sector) => !!sector.path);
      });
    });
  }
  /**
   * the values written into the chart when showValues is set; values of zero on bars and values that do not fit their stacked segment or doughnut slice are left out
   */
  get valueLabels() {
    return this.memo("valueLabels", () => {
      if (!this.input.showValues || this.input.hidesValues) return [];
      const text = (series, category) => this.labelValue(this.input.series[series].values[category], series);
      if (this.isDoughnut) {
        const rings = this.rings;
        return this.sectors.filter((sector) => sector.ratio >= SPICE_CHART_MULTI_DIMENSIONAL.MIN_LABEL_SHARE && rings.radii[sector.category].outer - rings.radii[sector.category].inner >= SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE).map((sector) => {
          const radii = rings.radii[sector.category];
          return { ...this.geometry.pointAt(rings.center, (radii.outer + radii.inner) / 2, sector.middle), text: text(sector.series, sector.category), anchor: "middle", color: this.geometry.labelColor(sector.color) };
        });
      }
      const lineLabels = this.lines.flatMap((line) => line.points.map((point) => ({ x: point.x, y: point.y - SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP - SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE / 2, text: this.isWaterfall ? this.labelValue(this.segments[line.series][point.category].to, line.series) : text(line.series, point.category), anchor: "middle", color: this.geometry.labelColor() })));
      const barLabels = this.rectangles.map((rectangle) => {
        const value = this.input.series[rectangle.series].values[rectangle.category];
        if (value == 0) return void 0;
        const label = text(rectangle.series, rectangle.category);
        const isNegative = value < 0;
        if (this.isStacked) {
          const fits = this.isHorizontal ? rectangle.width >= label.length * SPICE_CHART_MULTI_DIMENSIONAL.CHAR_WIDTH + SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP : rectangle.height >= SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE + 2;
          return fits ? { x: rectangle.x + rectangle.width / 2, y: rectangle.y + rectangle.height / 2, text: label, anchor: "middle", color: this.geometry.labelColor(rectangle.color) } : void 0;
        }
        return this.isHorizontal ? { x: isNegative ? rectangle.x - SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP : rectangle.x + rectangle.width + SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP, y: rectangle.y + rectangle.height / 2, text: label, anchor: isNegative ? "end" : "start", color: this.geometry.labelColor() } : { x: rectangle.x + rectangle.width / 2, y: isNegative ? rectangle.y + rectangle.height + SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP + SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE / 2 : rectangle.y - SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP - SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE / 2, text: label, anchor: "middle", color: this.geometry.labelColor() };
      }).filter((label) => !!label);
      const wedgeLabels = this.wedges.map((wedge) => {
        const value = this.input.series[wedge.series].values[wedge.category];
        if (value == 0) return void 0;
        if (!this.isStacked) return { ...wedge.outside, text: text(wedge.series, wedge.category), anchor: "middle", color: this.geometry.labelColor() };
        return wedge.thickness >= SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE + 2 ? { ...wedge.inside, text: text(wedge.series, wedge.category), anchor: "middle", color: this.geometry.labelColor(wedge.color) } : void 0;
      }).filter((label) => !!label);
      return [...barLabels, ...wedgeLabels, ...lineLabels];
    });
  }
  /**
   * a value of a series as spice displays numbers, in the decimals and currency of the series, otherwise of the chart
   * @param value
   * @param series
   */
  formatValue(value, series) {
    const col = this.input.cols[series];
    return this.input.formatter.formatValue(value, col?.precision ?? this.input.precision, col?.currencyId ?? this.input.currencyId, this.input.unit);
  }
  /**
   * a value of a series as written into the chart, shortened to thousands, millions and billions when the chart is set to
   * @param value
   * @param series
   */
  labelValue(value, series) {
    if (!this.input.shortValues) return this.formatValue(value, series);
    const col = this.input.cols[series];
    return this.input.formatter.formatShortValue(value, col?.precision ?? this.input.precision, col?.currencyId ?? this.input.currencyId, this.input.unit);
  }
  /**
   * the value of a series in a category as it is drawn, zero for a hidden series
   * @param series
   * @param category
   */
  shownValue(series, category) {
    const value = this.input.hiddenSeries.includes(series) ? 0 : this.input.series[series].values[category];
    const previous = this.input.previousValues?.[series]?.[category];
    return previous == null ? value : previous + (value - previous) * this.input.progress;
  }
  /**
   * the progress the values grow out of the zero line with, the full values when they move from previous values instead
   */
  get growth() {
    return this.input.previousValues ? 1 : this.input.progress;
  }
  /**
   * the share of the space on the category axis or of the rings the category takes, one unless weights are set
   * @param category
   */
  categoryWeight(category) {
    return this.input.categoryWeights?.[category] ?? 1;
  }
  /**
   * the weights of all categories added up, the number of categories unless weights are set
   */
  get totalCategoryWeight() {
    return this.memo("totalCategoryWeight", () => this.input.categories.reduce((sum, label, category) => sum + this.categoryWeight(category), 0));
  }
  /**
   * the scale of a value axis fitted to the shown series scaled on it, rounded to steps that read well; lines that are neither stacked nor areas are scaled to their values only
   * @param axis
   */
  scaleFor(axis) {
    if (this.input.stacking == "percent") return { min: 0, max: 100, step: 25 };
    if (this.input.interpolatesScale && this.input.previousValues && this.input.progress > 0 && this.input.progress < 1 && !this.isLogarithmic) {
      const start = new _SpiceChartMultiDimensionalLayout({ ...this.input, progress: 0 }).scales[axis];
      const end = new _SpiceChartMultiDimensionalLayout({ ...this.input, progress: 1 }).scales[axis];
      const between = (from, to) => from + (to - from) * this.input.progress;
      return { min: between(start.min, end.min), max: between(start.max, end.max), step: between(start.step, end.step) };
    }
    if (this.input.keepsScale && this.input.previousValues && this.input.progress < 1 && !this.isLogarithmic) {
      return new _SpiceChartMultiDimensionalLayout({ ...this.input, progress: 1 }).scales[axis];
    }
    const plots = this.seriesPlots;
    const indexes = plots.map((plot, index) => index).filter((index) => plots[index].axis == axis && !this.input.hiddenSeries.includes(index));
    const segments = indexes.flatMap((index) => this.segments[index]);
    if (this.isLogarithmic) return this.logarithmicScale(segments);
    const fromZero = this.isStacked || this.hasBars || indexes.some((index) => plots[index].isArea);
    const values = segments.flatMap((segment) => fromZero ? [segment.from, segment.to] : [segment.to]);
    if (values.length == 0) return { min: 0, max: 1, step: 1 };
    return this.geometry.niceScale(Math.min(...values), Math.max(...values), SPICE_CHART_MULTI_DIMENSIONAL.TICK_COUNT);
  }
  /**
   * the ticks of a value axis with the position and the label they are rendered at
   * @param axis
   */
  ticksFor(axis) {
    return this.tickValues(axis).map((tick) => ({ position: this.valueToPosition(tick.value, axis), label: tick.label }));
  }
  /**
   * the values and labels of the ticks of a value axis, powers of ten on a logarithmic axis
   * @param axis
   */
  tickValues(axis) {
    const scale = this.scales[axis];
    const ticks = [];
    if (this.isLogarithmic) {
      for (let value = scale.min; value <= scale.max * 1.001; value *= scale.step) {
        ticks.push({ value, label: this.input.formatter.tickLabel(value, value) });
      }
      return ticks;
    }
    for (let value = scale.min; value <= scale.max + scale.step / 2; value += scale.step) {
      ticks.push({ value, label: this.input.formatter.tickLabel(value, scale.step) + (this.input.stacking == "percent" ? "%" : "") });
    }
    return ticks;
  }
  /**
   * the width the tick labels of a value axis need beside the plot area, at least the default margin
   * @param axis
   */
  axisLabelWidth(axis) {
    const longest = this.tickValues(axis).reduce((length, tick) => Math.max(length, tick.label.length), 0);
    const width = Math.max(SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_LEFT, longest * SPICE_CHART_MULTI_DIMENSIONAL.CHAR_WIDTH + 12);
    if (this.input.interpolatesScale && this.input.previousValues) {
      if (this.input.progress <= 0 || this.input.progress >= 1) return width;
      const start = new _SpiceChartMultiDimensionalLayout({ ...this.input, progress: 0 }).axisLabelWidth(axis);
      const end = new _SpiceChartMultiDimensionalLayout({ ...this.input, progress: 1 }).axisLabelWidth(axis);
      return start + (end - start) * this.input.progress;
    }
    if (this.input.previousValues && this.input.progress < 1) {
      return Math.max(width, new _SpiceChartMultiDimensionalLayout({ ...this.input, progress: 1 }).axisLabelWidth(axis));
    }
    return width;
  }
  /**
   * the steps of a series drawn as a waterfall, every value running from the end of the one before
   * @param series
   */
  waterfallSegments(series) {
    return this.geometry.waterfallSteps(this.input.categories.map((label, category) => this.shownValue(series, category)), this.input.waterfall == "falling");
  }
  /**
   * the start and the end of a value as currently drawn, growing out of the zero line while the chart animates in
   * @param series
   * @param category
   */
  drawnSegment(series, category) {
    const segment = this.segments[series][category];
    const progress = this.growth;
    return { from: segment.from * progress, to: segment.to * progress };
  }
  /**
   * the points a line runs through for the given values, two per category for a stepped area so the line runs flat across the band
   * @param values
   * @param isStepped
   * @param axis
   */
  linePoints(values, isStepped, axis) {
    const left = this.plot.left;
    if (!isStepped) return values.map((value, category) => ({ x: left + this.categoryPosition(category), y: this.valueToY(value, axis) }));
    return values.flatMap((value, category) => {
      const band = this.bands[category];
      return [{ x: left + band.start, y: this.valueToY(value, axis) }, { x: left + band.start + band.size, y: this.valueToY(value, axis) }];
    });
  }
  /**
   * the position of a category on the category axis, measured from the start of the plot area; lines alone run from edge to edge, next to bars or as stepped areas they keep to the middle of the bands
   * @param index
   */
  categoryPosition(index) {
    if (this.isHorizontal || this.hasBars || this.seriesPlots.some((plot) => plot.plotType == "SteppedArea")) return this.bands[index].center;
    const count = this.totalCategoryWeight;
    const before = this.input.categories.slice(0, index).reduce((sum, label, category) => sum + this.categoryWeight(category), 0);
    return count > 1 ? before * this.plot.width / (count - 1) : this.plot.width / 2;
  }
  /**
   * the vertical coordinate of a value in the svg for the charts with a vertical value axis
   * @param value
   * @param axis
   */
  valueToY(value, axis = "primary") {
    return this.plot.top + this.plot.height - this.valueToPosition(value, axis);
  }
  /**
   * the distance of the given value from the start of a value axis, in pixels, values below the start of a logarithmic axis are drawn at its start
   * @param value
   * @param axis
   */
  valueToPosition(value, axis = "primary") {
    return this.valueRatio(value, axis) * (this.isHorizontal ? this.plot.width : this.plot.height);
  }
  /**
   * the share of a value axis the given value reaches, from zero at its start to one at its end, values below the start of a logarithmic axis at its start
   * @param value
   * @param axis
   */
  valueRatio(value, axis) {
    const scale = this.scales[axis];
    if (this.isLogarithmic) {
      const span2 = Math.log10(scale.max) - Math.log10(scale.min);
      return span2 > 0 ? (Math.log10(Math.max(value, scale.min)) - Math.log10(scale.min)) / span2 : 0;
    }
    const span = scale.max - scale.min;
    return span > 0 ? (value - scale.min) / span : 0;
  }
  /**
   * the angle a category is drawn at in a polar chart, measured clockwise from twelve o'clock
   * @param category
   */
  categoryAngle(category) {
    return category * 360 / Math.max(this.input.categories.length, 1);
  }
  /**
   * a series of a polar chart drawn as closed line around the center, an area filled down to the center or, stacked, down to the series below
   * @param color
   * @param seriesIndex
   * @param segments the drawn segments of the series by category
   * @param plot how the series is drawn
   */
  polarLine(color, seriesIndex, segments, plot) {
    const frame = this.polarFrame;
    const at = (value, category) => this.geometry.pointAt(frame, this.valueRatio(value, plot.axis) * frame.radius, this.categoryAngle(category));
    const upper = segments.map((segment, category) => at(segment.to, category));
    const closed = (points) => `${this.geometry.linePath([...points, points[0]], plot.isSmooth, SPICE_CHART_MULTI_DIMENSIONAL.SPLINE_TENSION)} Z`;
    const line = closed(upper);
    const lower = this.isStacked ? ` ${closed(segments.map((segment, category) => at(segment.from, category)).reverse())}` : "";
    return {
      line,
      area: plot.isArea ? `${line}${lower}` : "",
      color,
      series: seriesIndex,
      points: upper.map((point, category) => ({ ...point, category }))
    };
  }
  /**
   * the scale of a logarithmic value axis, from the power of ten below the smallest positive value to the one above the largest, the step being the factor between two ticks
   * @param segments the segments of the series scaled on the axis
   */
  logarithmicScale(segments) {
    const values = segments.map((segment) => segment.to).filter((value) => value > 0);
    if (values.length == 0) return { min: 1, max: 10, step: 10 };
    const min = Math.pow(10, Math.floor(Math.log10(Math.min(...values))));
    const max = Math.pow(10, Math.ceil(Math.log10(Math.max(...values))));
    return { min, max: max > min ? max : min * 10, step: 10 };
  }
  /**
   * returns the value computed for the given key, computing it on first use
   * @param key
   * @param compute
   */
  memo(key, compute) {
    if (!this.cache.has(key)) this.cache.set(key, compute());
    return this.cache.get(key);
  }
};

// src/include/spicecharts/spicechartfunnel.ts
var SPICE_CHART_FUNNEL = {
  /**
   * the space around the funnel
   */
  MARGIN: 8,
  /**
   * the font size of the labels
   */
  FONT_SIZE: 11,
  /**
   * the font size of the stage totals
   */
  TOTAL_FONT_SIZE: 14,
  /**
   * the width one character of a label takes, used to reserve space for it
   */
  CHAR_WIDTH: 6,
  /**
   * the space the stage headers take above a horizontal funnel
   */
  HEADER_HEIGHT: 58,
  /**
   * the opacity of the bands that are not hovered
   */
  HOVER_OPACITY: 0.4,
  /**
   * the opacity of the legend entry of a hidden series
   */
  HIDDEN_OPACITY: 0.4,
  /**
   * the height of the tooltip
   */
  TOOLTIP_HEIGHT: 20,
  /**
   * the share of the width a legend rendered on the side takes
   */
  LEGEND_WIDTH: 30
};
var SpiceChartFunnelLayout = class {
  /**
   * @param input what the chart is laid out from
   */
  constructor(input) {
    this.input = input;
    /**
     * the scale, line and ring geometry the spice charts share
     */
    this.geometry = new SpiceChartGeometry();
    /**
     * the values computed so far, every one is computed once per layout
     */
    this.cache = /* @__PURE__ */ new Map();
  }
  /**
   * true when the funnel shows one series, its stages are then colored one by one
   */
  get isSingleSeries() {
    return this.memo("isSingleSeries", () => this.input.cols.length == 1);
  }
  /**
   * true when the stages follow each other from left to right
   */
  get isHorizontal() {
    return this.memo("isHorizontal", () => this.input.orientation == "horizontal");
  }
  /**
   * the total of the shown series in every stage
   */
  get totals() {
    return this.memo("totals", () => this.input.stageLabels.map((label, stage) => this.input.values.reduce((total, values, series) => total + (this.input.hiddenSeries.includes(series) ? 0 : values[stage]), 0)));
  }
  /**
   * the viewbox of the svg, mapping one unit of the coordinate system to one pixel
   */
  get viewBox() {
    return this.memo("viewBox", () => `0 0 ${this.input.size.width} ${this.input.size.height}`);
  }
  /**
   * the area the funnel flows through, the stage headers are placed above it or on its left
   */
  get plot() {
    return this.memo("plot", () => {
      const header = this.isHorizontal ? { left: 0, top: SPICE_CHART_FUNNEL.HEADER_HEIGHT } : { left: this.headerWidth, top: 0 };
      return {
        left: SPICE_CHART_FUNNEL.MARGIN + header.left,
        top: SPICE_CHART_FUNNEL.MARGIN + header.top,
        width: Math.max(this.input.size.width - 2 * SPICE_CHART_FUNNEL.MARGIN - header.left, 0),
        height: Math.max(this.input.size.height - 2 * SPICE_CHART_FUNNEL.MARGIN - header.top, 0)
      };
    });
  }
  /**
   * the width the stage headers take on the left of a vertical funnel, fitted to the longest label but at most a third of the chart
   */
  get headerWidth() {
    return this.memo("headerWidth", () => {
      const longest = this.input.stageLabels.reduce((length, label) => Math.max(length, label.length), 0);
      return Math.min(Math.max(longest * SPICE_CHART_FUNNEL.CHAR_WIDTH, SPICE_CHART_FUNNEL.TOTAL_FONT_SIZE * 5) + 16, this.input.size.width / 3);
    });
  }
  /**
   * the length every stage takes along the flow of the funnel
   */
  get stageLength() {
    return this.memo("stageLength", () => (this.isHorizontal ? this.plot.width : this.plot.height) / Math.max(this.input.stageLabels.length, 1));
  }
  /**
   * the stages with their total, their share as the funnel is set to show it and their position along the flow
   */
  get stages() {
    return this.memo("stages", () => {
      const totals = this.totals;
      return this.input.stageLabels.map((label, stage) => ({
        label,
        total: this.labelValue(totals[stage]),
        share: this.stageShare(stage),
        position: (this.isHorizontal ? this.plot.left : this.plot.top) + stage * this.stageLength
      }));
    });
  }
  /**
   * a value as written into the funnel, shortened to thousands, millions and billions when the funnel is set to
   * @param value
   */
  labelValue(value) {
    return this.input.shortValues ? this.input.formatter.formatShortValue(value, this.input.precision, this.input.currencyId) : this.input.formatter.formatValue(value, this.input.precision, this.input.currencyId);
  }
  /**
   * the share of a stage as a percentage of the total of all stages or of the first stage, empty when the funnel shows no share or there is nothing to compare with
   * @param stage
   */
  stageShare(stage) {
    const totals = this.totals;
    const share = this.input.share ?? "first";
    if (share == "none" || share == "first" && stage == 0) return "";
    const base = share == "total" ? totals.reduce((sum, total) => sum + total, 0) : totals[0] ?? 0;
    return base > 0 ? `${this.input.formatter.formatValue(totals[stage] / base * 100, 1)}%` : "";
  }
  /**
   * the bands of the series in every stage, stacked across the funnel around its middle and flowing in a smooth curve into their band in the next stage
   */
  get segments() {
    return this.memo("segments", () => {
      const edges = this.edges;
      const length = this.stageLength;
      const start = this.isHorizontal ? this.plot.left : this.plot.top;
      const count = this.input.stageLabels.length;
      return this.input.cols.flatMap((col, series) => this.input.hiddenSeries.includes(series) ? [] : this.input.stageLabels.map((label, stage) => {
        const from = edges[series][stage];
        const to = edges[series][Math.min(stage + 1, count - 1)];
        const flowStart = start + stage * length;
        const flowEnd = flowStart + length;
        const flowMiddle = flowStart + length / 2;
        return {
          path: this.bandPath([flowStart, flowMiddle, flowEnd], from, to),
          series,
          stage,
          color: this.seriesColor(series, stage),
          center: this.point(flowStart + length / 4, (from.low + from.high) / 2)
        };
      }));
    });
  }
  /**
   * the values written into the bands when showValues is set, left out where the band is too thin for its value
   */
  get valueLabels() {
    return this.memo("valueLabels", () => {
      if (!this.input.showValues || this.input.hidesValues) return [];
      const edges = this.edges;
      return this.segments.map((segment) => {
        const text = this.labelValue(this.input.values[segment.series][segment.stage]);
        const thickness = edges[segment.series][segment.stage].high - edges[segment.series][segment.stage].low;
        const fits = this.isHorizontal ? thickness >= SPICE_CHART_FUNNEL.FONT_SIZE + 2 : thickness >= text.length * SPICE_CHART_FUNNEL.CHAR_WIDTH + 4;
        return fits ? { ...segment.center, text, color: this.geometry.labelColor(segment.color) } : void 0;
      }).filter((label) => !!label);
    });
  }
  /**
   * the low and high edge of the band of every series in every stage across the funnel, the series stacked around the middle in proportion to the largest stage
   */
  get edges() {
    return this.memo("edges", () => {
      const cross = this.isHorizontal ? { start: this.plot.top, size: this.plot.height } : { start: this.plot.left, size: this.plot.width };
      const middle = cross.start + cross.size / 2;
      const largest = Math.max(...this.totals, 0);
      const progress = this.input.progress;
      const scale = (value) => largest > 0 ? value / largest * cross.size * progress : 0;
      const offsets = this.totals.map((total) => middle - scale(total) / 2);
      return this.input.values.map((values, series) => values.map((value, stage) => {
        const thickness = this.input.hiddenSeries.includes(series) ? 0 : scale(value);
        const low = offsets[stage];
        offsets[stage] += thickness;
        return { low, high: low + thickness };
      }));
    });
  }
  /**
   * the color of a series, of the stage when the funnel shows a single series
   * @param series
   * @param stage
   */
  seriesColor(series, stage) {
    const palette = this.input.palette;
    return palette[(this.isSingleSeries ? stage : series) % palette.length];
  }
  /**
   * a point of the funnel from its position along the flow and across it
   * @param flow
   * @param cross
   */
  point(flow, cross) {
    return this.isHorizontal ? { x: flow, y: cross } : { x: cross, y: flow };
  }
  /**
   * the path of a band from its edges at the start of a stage to its edges at the start of the next one, the edges flowing in a curve that leaves and arrives flat
   * @param flow the start, the middle and the end of the stage along the flow
   * @param from the edges at the start of the stage
   * @param to the edges at the start of the next stage
   */
  bandPath(flow, from, to) {
    const [start, middle, end] = flow;
    const at = (flowPosition, cross) => {
      const point = this.point(flowPosition, cross);
      return `${point.x.toFixed(2)} ${point.y.toFixed(2)}`;
    };
    return `M ${at(start, from.low)} C ${at(middle, from.low)} ${at(middle, to.low)} ${at(end, to.low)} L ${at(end, to.high)} C ${at(middle, to.high)} ${at(middle, from.high)} ${at(start, from.high)} Z`;
  }
  /**
   * returns the value computed for the given key, computing it on first use
   * @param key
   * @param compute
   */
  memo(key, compute) {
    if (!this.cache.has(key)) this.cache.set(key, compute());
    return this.cache.get(key);
  }
};

// src/include/spicecharts/spicechartrenderer.ts
var SPICE_CHART_SVG = {
  /**
   * the font the texts are written in unless the chart sets another one
   */
  FONT_FAMILY: "Arial, Helvetica, sans-serif",
  /**
   * the font size of the title
   */
  TITLE_FONT_SIZE: 14,
  /**
   * the height the title takes above the chart
   */
  TITLE_HEIGHT: 26,
  /**
   * the font size of the legend
   */
  LEGEND_FONT_SIZE: 11,
  /**
   * the height of a row of the legend
   */
  LEGEND_ROW_HEIGHT: 18,
  /**
   * the size of the color swatch of a legend entry
   */
  LEGEND_SWATCH: 10,
  /**
   * the space between two legend entries in a row
   */
  LEGEND_GAP: 14,
  /**
   * the width a character of the legend takes, used to lay the entries out
   */
  LEGEND_CHAR_WIDTH: 6
};
function renderSpiceChart(spec) {
  return new SpiceChartSvgRenderer(spec).render();
}
var SpiceChartSvgRenderer = class {
  /**
   * @param spec the chart with its data, settings, size and number format
   */
  constructor(spec) {
    this.spec = spec;
    const numberFormat = spec.numberFormat;
    this.formatter = new SpiceChartFormatter({
      decimalSeparator: numberFormat.decimalSeparator,
      groupSeparator: numberFormat.groupSeparator,
      defaultPrecision: numberFormat.defaultPrecision,
      postfixes: numberFormat.postfixes,
      currencySymbol: (currencyId) => numberFormat.currencySymbols?.[currencyId] ?? ""
    });
    this.palette = spec.colors?.length > 0 ? spec.colors : SPICE_CHART_DEFAULT_COLORS;
  }
  /**
   * the svg of the chart, its title above and its legend on the side the chart sets
   */
  render() {
    const { width, height } = this.spec;
    const top = this.spec.title ? SPICE_CHART_SVG.TITLE_HEIGHT : 0;
    const legend = this.legendEntries();
    const position = this.spec.legendPosition ?? "bottom";
    const isSide = position == "left" || position == "right";
    const legendWidth = isSide ? width * SPICE_CHART_MULTI_DIMENSIONAL.LEGEND_WIDTH / 100 : width;
    const legendHeight = legend.length > 0 ? isSide ? 0 : this.legendRows(legend, legendWidth).length * SPICE_CHART_SVG.LEGEND_ROW_HEIGHT + 4 : 0;
    const sideWidth = legend.length > 0 && isSide ? legendWidth : 0;
    const box = {
      x: position == "left" ? sideWidth : 0,
      y: top + (position == "top" ? legendHeight : 0),
      width: Math.max(width - sideWidth, 0),
      height: Math.max(height - top - legendHeight, 0)
    };
    const parts = [
      this.spec.title ? this.text(width / 2, SPICE_CHART_SVG.TITLE_FONT_SIZE + 4, this.spec.title, { "text-anchor": "middle", "font-size": SPICE_CHART_SVG.TITLE_FONT_SIZE, "font-weight": "bold", fill: "#181818" }) : "",
      `<g transform="translate(${this.number(box.x)} ${this.number(box.y)})">${this.chart({ width: box.width, height: box.height })}</g>`,
      this.legend(legend, position, box, legendWidth)
    ];
    return `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}" viewBox="0 0 ${width} ${height}" font-family="${this.escape(this.spec.fontFamily ?? SPICE_CHART_SVG.FONT_FAMILY)}">${parts.join("")}</svg>`;
  }
  /**
   * the markup of the chart itself in a box of the given size
   * @param size
   */
  chart(size) {
    switch (this.spec.renderer) {
      case "funnel":
        return this.funnel(size);
      case "multidimensional":
        return this.multiDimensional(size);
      default:
        return this.oneDimensional(size);
    }
  }
  /**
   * the values of a single series with their label and color, colored one by one for a pie or doughnut and for several colors, otherwise in one color
   */
  items() {
    const values = this.spec.series[0]?.values ?? [];
    const perValue = isCircularSpiceChart(this.spec.chartType) || this.spec.colors?.length > 1;
    return this.spec.categories.map((label, index) => ({
      label,
      value: Number(values[index] ?? 0),
      color: this.spec.categoryColors?.[index] ?? this.palette[perValue ? index % this.palette.length : 0]
    }));
  }
  /**
   * the markup of a one dimensional chart
   * @param size
   */
  oneDimensional(size) {
    const items = this.items();
    const layout = new SpiceChartOneDimensionalLayout({
      chartType: this.spec.chartType,
      items,
      shownValues: items.map((item) => item.value),
      hiddenIndexes: [],
      previousValues: {},
      unit: this.spec.unit ?? "",
      precision: this.spec.precision,
      currencyId: this.spec.currencyId,
      showValues: !!this.spec.showValues,
      shortValues: !!this.spec.shortValues,
      smooth: !!this.spec.smooth,
      waterfall: this.spec.waterfall ?? "none",
      outsideLabels: this.spec.showLegend === false,
      size,
      progress: 1,
      formatter: this.formatter
    });
    const c = SPICE_CHART_ONE_DIMENSIONAL;
    const plot = layout.plot;
    const isBar = this.spec.chartType == "Bar";
    const out = [];
    if (layout.isCircular) {
      layout.slices.forEach((slice) => out.push(this.element("path", { d: slice.path, fill: slice.color, stroke: "#ffffff", "stroke-width": 1 })));
      layout.sliceLabels.forEach((label) => out.push(
        this.element("path", { d: label.connector, fill: "none", stroke: label.color, "stroke-width": 1 }) + this.text(label.x, label.y, label.text, { "text-anchor": label.anchor, "dominant-baseline": "middle", "font-size": c.FONT_SIZE, fill: "#444444" })
      ));
    } else {
      layout.valueTicks.forEach((tick) => out.push(isBar ? this.line(plot.left + tick.position, plot.top, plot.left + tick.position, plot.top + plot.height, "#e5e5e5") + this.text(plot.left + tick.position, plot.top + plot.height + c.MARGIN_BOTTOM / 2 + c.FONT_SIZE / 2, tick.label, { "text-anchor": "middle", "font-size": c.FONT_SIZE, fill: "#747474" }) : this.line(plot.left, plot.top + plot.height - tick.position, plot.left + plot.width, plot.top + plot.height - tick.position, "#e5e5e5") + this.text(plot.left - 8, plot.top + plot.height - tick.position, tick.label, { "text-anchor": "end", "dominant-baseline": "middle", "font-size": c.FONT_SIZE, fill: "#747474" })));
      layout.categoryLabels.forEach((label) => out.push(isBar ? this.text(plot.left - 8, plot.top + label.position, label.text, { "text-anchor": "end", "dominant-baseline": "middle", "font-size": c.FONT_SIZE, fill: "#747474" }) : this.text(plot.left + label.position, plot.top + plot.height + c.MARGIN_BOTTOM / 2 + c.FONT_SIZE / 2, label.text, { "text-anchor": "middle", "font-size": c.FONT_SIZE, fill: "#747474" })));
      if (this.spec.chartType == "Line") {
        out.push(this.element("path", { d: layout.areaPath, fill: items[0]?.color, "fill-opacity": 0.1, stroke: "none" }));
        out.push(this.element("path", { d: layout.linePath, fill: "none", stroke: items[0]?.color, "stroke-width": c.LINE_WIDTH, "stroke-linejoin": "round", "stroke-linecap": "round" }));
        layout.points.forEach((point) => out.push(this.element("circle", { cx: point.x, cy: point.y, r: c.POINT_RADIUS, fill: items[point.index].color, stroke: "#ffffff", "stroke-width": 1.5 })));
      } else {
        layout.rectangles.forEach((rectangle) => out.push(this.element("rect", { x: rectangle.x, y: rectangle.y, width: rectangle.width, height: rectangle.height, rx: 2, fill: rectangle.color })));
      }
      out.push(isBar ? this.line(plot.left + layout.zeroPosition, plot.top, plot.left + layout.zeroPosition, plot.top + plot.height, "#c9c9c9") : this.line(plot.left, plot.top + plot.height - layout.zeroPosition, plot.left + plot.width, plot.top + plot.height - layout.zeroPosition, "#c9c9c9"));
    }
    layout.valueLabels.forEach((label) => out.push(this.text(label.x, label.y, label.text, { "text-anchor": label.anchor, "dominant-baseline": "middle", "font-size": c.FONT_SIZE, fill: label.color })));
    return out.join("");
  }
  /**
   * the series as the multi dimensional chart and the funnel expect them
   */
  cols() {
    return this.spec.series.map((series, index) => ({
      id: String(index),
      label: series.label,
      plotType: series.plotType,
      axis: series.axis,
      precision: series.precision,
      currencyId: series.currencyId
    }));
  }
  /**
   * the markup of a multi dimensional chart, its series layered in the order of their definition with the first one in front
   * @param size
   */
  multiDimensional(size) {
    const layout = new SpiceChartMultiDimensionalLayout({
      chartType: this.spec.chartType,
      cols: this.cols(),
      categories: this.spec.categories,
      series: this.spec.series.map((series, index) => ({ label: series.label, color: series.color ?? this.palette[index % this.palette.length], values: series.values.map((value) => Number(value ?? 0)) })),
      stacking: this.spec.stacking ?? "none",
      logarithmic: !!this.spec.logarithmic,
      waterfall: this.spec.waterfall ?? "none",
      polar: !!this.spec.polar,
      unit: this.spec.unit ?? "",
      precision: this.spec.precision,
      currencyId: this.spec.currencyId,
      showValues: !!this.spec.showValues,
      shortValues: !!this.spec.shortValues,
      size,
      hiddenSeries: [],
      progress: 1,
      formatter: this.formatter
    });
    const c = SPICE_CHART_MULTI_DIMENSIONAL;
    const plot = layout.plot;
    const out = [];
    const clip = "spice-chart-plot";
    if (layout.isDoughnut) {
      layout.sectors.forEach((sector) => out.push(this.element("path", { d: sector.path, fill: sector.color, stroke: "#ffffff", "stroke-width": 1 })));
    } else if (layout.isPolar) {
      const frame = layout.polarFrame;
      layout.polarGrid.circles.forEach((circle) => out.push(
        this.element("circle", { cx: frame.x, cy: frame.y, r: circle.radius, fill: "none", stroke: "#e5e5e5", "stroke-width": 1 }) + this.text(frame.x + 4, circle.y, circle.label, { "dominant-baseline": "middle", "font-size": c.FONT_SIZE, fill: "#747474" })
      ));
      layout.polarGrid.spokes.forEach((spoke) => out.push(
        this.line(frame.x, frame.y, spoke.x, spoke.y, "#e5e5e5") + this.text(spoke.labelX, spoke.labelY, spoke.label, { "text-anchor": spoke.anchor, "dominant-baseline": "middle", "font-size": c.FONT_SIZE, fill: "#747474" })
      ));
    } else {
      out.push(`<defs><clipPath id="${clip}">${this.element("rect", { x: plot.left, y: plot.top, width: plot.width, height: plot.height })}</clipPath></defs>`);
      layout.valueTicks.forEach((tick) => out.push(layout.isHorizontal ? this.line(plot.left + tick.position, plot.top, plot.left + tick.position, plot.top + plot.height, "#e5e5e5") + this.text(plot.left + tick.position, plot.top + plot.height + c.MARGIN_BOTTOM / 2 + c.FONT_SIZE / 2, tick.label, { "text-anchor": "middle", "font-size": c.FONT_SIZE, fill: "#747474" }) : this.line(plot.left, plot.top + plot.height - tick.position, plot.left + plot.width, plot.top + plot.height - tick.position, "#e5e5e5") + this.text(plot.left - 8, plot.top + plot.height - tick.position, tick.label, { "text-anchor": "end", "dominant-baseline": "middle", "font-size": c.FONT_SIZE, fill: "#747474" })));
      layout.secondaryTicks.forEach((tick) => out.push(this.text(plot.left + plot.width + 8, plot.top + plot.height - tick.position, tick.label, { "dominant-baseline": "middle", "font-size": c.FONT_SIZE, fill: "#747474" })));
      layout.categoryLabels.forEach((label) => out.push(layout.isHorizontal ? this.text(plot.left - 8, plot.top + label.position, label.text, { "text-anchor": "end", "dominant-baseline": "middle", "font-size": c.FONT_SIZE, fill: "#747474" }) : this.text(plot.left + label.position, plot.top + plot.height + c.MARGIN_BOTTOM / 2 + c.FONT_SIZE / 2, label.text, { "text-anchor": "middle", "font-size": c.FONT_SIZE, fill: "#747474" })));
    }
    layout.layers.forEach((layer) => {
      layer.rectangles.forEach((rectangle) => out.push(this.element("rect", { x: rectangle.x, y: rectangle.y, width: rectangle.width, height: rectangle.height, rx: 2, fill: rectangle.color })));
      layer.wedges.forEach((wedge) => out.push(this.element("path", { d: wedge.path, fill: wedge.color, stroke: "#ffffff", "stroke-width": 1 })));
      if (!layer.line) return;
      const clipPath = layout.isPolar ? void 0 : `url(#${clip})`;
      if (layer.line.area) out.push(this.element("path", { d: layer.line.area, fill: layer.line.color, "fill-opacity": c.AREA_OPACITY, "fill-rule": "evenodd", stroke: "none", "clip-path": clipPath }));
      out.push(this.element("path", { d: layer.line.line, fill: "none", stroke: layer.line.color, "stroke-width": c.LINE_WIDTH, "stroke-linejoin": "round", "stroke-linecap": "round", "clip-path": clipPath }));
      layer.line.points.forEach((point) => out.push(this.element("circle", { cx: point.x, cy: point.y, r: c.POINT_RADIUS, fill: layer.line.color, stroke: "#ffffff", "stroke-width": 1.5 })));
    });
    if (!layout.isDoughnut && !layout.isPolar) {
      out.push(layout.isHorizontal ? this.line(plot.left + layout.zeroPosition, plot.top, plot.left + layout.zeroPosition, plot.top + plot.height, "#c9c9c9") : this.line(plot.left, plot.top + plot.height - layout.zeroPosition, plot.left + plot.width, plot.top + plot.height - layout.zeroPosition, "#c9c9c9"));
    }
    layout.valueLabels.forEach((label) => out.push(this.text(label.x, label.y, label.text, { "text-anchor": label.anchor, "dominant-baseline": "middle", "font-size": c.FONT_SIZE, fill: label.color })));
    return out.join("");
  }
  /**
   * the markup of a funnel with its stage headers, dividers, bands and values
   * @param size
   */
  funnel(size) {
    const isSingle = this.spec.series.length == 1;
    const palette = isSingle ? this.spec.categories.map((label, index) => this.spec.categoryColors?.[index] ?? this.palette[index % this.palette.length]) : this.spec.series.map((series, index) => series.color ?? this.palette[index % this.palette.length]);
    const layout = new SpiceChartFunnelLayout({
      cols: this.cols(),
      stageLabels: this.spec.categories,
      values: this.spec.series.map((series) => this.spec.categories.map((label, index) => Math.max(Number(series.values[index] ?? 0), 0))),
      orientation: this.spec.orientation ?? "vertical",
      share: this.spec.funnelShare,
      palette,
      precision: this.spec.precision,
      currencyId: this.spec.currencyId,
      showValues: !!this.spec.showValues,
      shortValues: !!this.spec.shortValues,
      size,
      hiddenSeries: [],
      progress: 1,
      formatter: this.formatter
    });
    const c = SPICE_CHART_FUNNEL;
    const plot = layout.plot;
    const out = [];
    layout.stages.forEach((stage, index) => {
      if (layout.isHorizontal) {
        if (index > 0) out.push(this.line(stage.position, c.MARGIN, stage.position, plot.top + plot.height, "#c9c9c9"));
        out.push(this.text(stage.position + 8, c.MARGIN + c.TOTAL_FONT_SIZE, stage.total, { "font-size": c.TOTAL_FONT_SIZE, fill: "#181818" }));
        out.push(this.text(stage.position + 8, c.MARGIN + c.TOTAL_FONT_SIZE + c.FONT_SIZE + 6, stage.label, { "font-size": c.FONT_SIZE, "font-weight": "bold", fill: "#444444" }));
        out.push(this.text(stage.position + 8, c.MARGIN + c.TOTAL_FONT_SIZE + 2 * c.FONT_SIZE + 10, stage.share, { "font-size": c.FONT_SIZE, fill: "#747474" }));
      } else {
        if (index > 0) out.push(this.line(c.MARGIN, stage.position, plot.left + plot.width, stage.position, "#c9c9c9"));
        out.push(this.text(c.MARGIN, stage.position + c.TOTAL_FONT_SIZE + 4, stage.total, { "font-size": c.TOTAL_FONT_SIZE, fill: "#181818" }));
        out.push(this.text(c.MARGIN, stage.position + c.TOTAL_FONT_SIZE + c.FONT_SIZE + 10, stage.label, { "font-size": c.FONT_SIZE, "font-weight": "bold", fill: "#444444" }));
        out.push(this.text(c.MARGIN, stage.position + c.TOTAL_FONT_SIZE + 2 * c.FONT_SIZE + 14, stage.share, { "font-size": c.FONT_SIZE, fill: "#747474" }));
      }
    });
    layout.segments.forEach((segment) => out.push(this.element("path", { d: segment.path, fill: segment.color })));
    layout.valueLabels.forEach((label) => out.push(this.text(label.x, label.y, label.text, { "text-anchor": "middle", "dominant-baseline": "middle", "font-size": c.FONT_SIZE, fill: label.color })));
    return out.join("");
  }
  /**
   * the entries of the legend: the values of a single series with their value, the series of the other charts; none when the chart shows no legend
   */
  legendEntries() {
    if (this.spec.renderer == "onedimensional") {
      const isCircular = isCircularSpiceChart(this.spec.chartType);
      if (!(this.spec.showLegend ?? isCircular)) return [];
      const series = this.spec.series[0];
      return this.items().map((item) => ({ label: `${item.label} (${this.formatter.formatValue(item.value, this.spec.precision ?? series?.precision, this.spec.currencyId ?? series?.currencyId, this.spec.unit ?? "")})`, color: item.color }));
    }
    if (this.spec.showLegend === false || this.spec.renderer == "funnel" && this.spec.series.length < 2) return [];
    return this.spec.series.map((series, index) => ({ label: series.label, color: series.color ?? this.palette[index % this.palette.length] }));
  }
  /**
   * the entries of a legend below or above the chart split into the rows they fit in
   * @param entries
   * @param width
   */
  legendRows(entries, width) {
    const rows = [[]];
    let used = 0;
    entries.forEach((entry) => {
      const entryWidth = SPICE_CHART_SVG.LEGEND_SWATCH + 4 + entry.label.length * SPICE_CHART_SVG.LEGEND_CHAR_WIDTH + SPICE_CHART_SVG.LEGEND_GAP;
      if (used + entryWidth > width && rows[rows.length - 1].length > 0) {
        rows.push([]);
        used = 0;
      }
      rows[rows.length - 1].push({ ...entry, width: entryWidth });
      used += entryWidth;
    });
    return rows;
  }
  /**
   * the markup of the legend, centered rows below or above the chart, a column on its left or right
   * @param entries
   * @param position
   * @param box the box the chart is drawn in
   * @param width the width the legend may take
   */
  legend(entries, position, box, width) {
    if (entries.length == 0) return "";
    const s = SPICE_CHART_SVG;
    const entry = (x, y, item, maxChars) => this.element("rect", { x, y: y - s.LEGEND_SWATCH / 2, width: s.LEGEND_SWATCH, height: s.LEGEND_SWATCH, rx: 2, fill: item.color }) + this.text(x + s.LEGEND_SWATCH + 4, y, maxChars && item.label.length > maxChars ? `${item.label.slice(0, Math.max(maxChars - 1, 1))}\u2026` : item.label, { "dominant-baseline": "middle", "font-size": s.LEGEND_FONT_SIZE, fill: "#444444" });
    if (position == "left" || position == "right") {
      const x = position == "right" ? box.x + box.width + 8 : 8;
      const maxChars = Math.floor((width - s.LEGEND_SWATCH - 16) / s.LEGEND_CHAR_WIDTH);
      const top = box.y + Math.max((box.height - entries.length * s.LEGEND_ROW_HEIGHT) / 2, 0) + s.LEGEND_ROW_HEIGHT / 2;
      return entries.map((item, index) => entry(x, top + index * s.LEGEND_ROW_HEIGHT, item, maxChars)).join("");
    }
    const rows = this.legendRows(entries, width);
    const start = position == "top" ? box.y - rows.length * s.LEGEND_ROW_HEIGHT - 4 : box.y + box.height + 4;
    return rows.map((row, rowIndex) => {
      const rowWidth = row.reduce((sum, item) => sum + item.width, 0) - s.LEGEND_GAP;
      let x = Math.max((width - rowWidth) / 2, 0);
      return row.map((item) => {
        const markup = entry(x, start + rowIndex * s.LEGEND_ROW_HEIGHT + s.LEGEND_ROW_HEIGHT / 2, item);
        x += item.width;
        return markup;
      }).join("");
    }).join("");
  }
  /**
   * a line between two points in the given color
   * @param x1
   * @param y1
   * @param x2
   * @param y2
   * @param color
   */
  line(x1, y1, x2, y2, color) {
    return this.element("line", { x1, y1, x2, y2, stroke: color, "stroke-width": 1 });
  }
  /**
   * a text at the given point
   * @param x
   * @param y
   * @param content
   * @param attributes
   */
  text(x, y, content, attributes) {
    if (!content) return "";
    return `<text${this.attributes({ x, y, ...attributes })}>${this.escape(content)}</text>`;
  }
  /**
   * an empty svg element with the given attributes, attributes without a value are left out
   * @param name
   * @param attributes
   */
  element(name, attributes) {
    return `<${name}${this.attributes(attributes)}/>`;
  }
  /**
   * the attributes of an element, numbers rounded to two decimals and the css variables of the frontend colors resolved to their fallback color
   * @param attributes
   */
  attributes(attributes) {
    return Object.entries(attributes).filter(([, value]) => value !== void 0 && value !== null && value !== "").map(([name, value]) => ` ${name}="${typeof value == "number" ? this.number(value) : this.escape(this.plainColor(value))}"`).join("");
  }
  /**
   * a color without the css variable the frontend wraps it in, the fallback color of the variable
   * @param value
   */
  plainColor(value) {
    return value.replace(/var\(--[\w-]+,\s*([^)]+)\)/g, "$1").trim();
  }
  /**
   * a number rounded to two decimals without trailing zeros
   * @param value
   */
  number(value) {
    return isFinite(value) ? String(Math.round(value * 100) / 100) : "0";
  }
  /**
   * a text with the characters that have a meaning in xml escaped
   * @param value
   */
  escape(value) {
    return String(value).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
  }
};
// Annotate the CommonJS export names for ESM import in node:
0 && (module.exports = {
  SPICE_CHART_SVG,
  SpiceChartSvgRenderer,
  renderSpiceChart
});
