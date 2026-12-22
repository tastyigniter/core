/*
 * Charts plugin (Chart.js)
 *
 * Data attributes:
 * - data-control="chart" - enables the plugin on an element
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    class ChartControl {
        constructor(element, options) {
            this.options = options
            this.el = element
            this.chartJs = null

            this.initChartJs()
        }

        initChartJs() {
            const chartOptions = (this.options.type === 'line') ? ChartControl.LINE_TYPE_OPTIONS : ChartControl.PIE_TYPE_OPTIONS
            this.options.options = Object.assign({}, this.options.options, chartOptions, ChartControl.DEFAULTS.options)
            this.chartJs = new Chart(this.el.querySelector('canvas'), this.options)
            this.chartJs.update()
        }

        unbind() {
            if (this.chartJs) this.chartJs.destroy()
            ti.widget.forget(this.el, 'chartControl')
            this.chartJs = null
        }
    }

    ChartControl.DEFAULTS = {
        alias: undefined,
        type: 'line',
        options: {
            responsive: true,
            maintainAspectRatio: false,
        },
    }

    ChartControl.LINE_TYPE_OPTIONS = {
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: function (value) {
                        if (value % 1 === 0) {
                            return value
                        }
                    },
                },
            },
            x: {
                type: 'time',
                time: {
                    unit: 'day',
                },
                gridLines: {
                    display: false,
                },
            },
        },
    }

    ChartControl.PIE_TYPE_OPTIONS = {
        plugins: {
            legend: {
                display: false,
            },
        },
    }

    ti.widget('chartControl', ChartControl, {selector: '[data-control="chart"]'})
})();
