import React, { useCallback, useEffect, useState } from "react";
import "./ExportDetails.css";

/**
 * Format a number using the Indian numbering system.
 */
const formatNumber = (value) => {
    return new Intl.NumberFormat("en-IN").format(Number(value || 0));
};

/**
 * Format seconds into a readable duration.
 */
const formatDuration = (seconds) => {
    if (seconds === null || seconds === undefined || seconds < 0) {
        return "Calculating...";
    }

    const totalSeconds = Math.floor(Number(seconds));

    if (!Number.isFinite(totalSeconds)) {
        return "Calculating...";
    }

    if (totalSeconds === 0) {
        return "Almost complete";
    }

    const hours = Math.floor(totalSeconds / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const remainingSeconds = totalSeconds % 60;

    const parts = [];

    if (hours > 0) parts.push(`${hours}h`);
    if (minutes > 0) parts.push(`${minutes}m`);

    if (hours === 0 && remainingSeconds > 0) {
        parts.push(`${remainingSeconds}s`);
    }

    return parts.join(" ") || "Less than a minute";
};

/**
 * Format a date/time value for display.
 */
const formatDateTime = (value) => {
    if (!value) {
        return "Not available";
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return "Not available";
    }

    return date.toLocaleString("en-IN", {
        day: "2-digit",
        month: "short",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
    });
};

/**
 * Return a readable label for an export status.
 */
const getStatusLabel = (status) => {
    const labels = {
        queued: "Queued",
        processing: "Processing",
        completed: "Completed",
        failed: "Failed",
        cancelled: "Cancelled",
    };

    return labels[status] || status || "Unknown";
};

/**
 * Check whether the export has reached a terminal state.
 */
const isTerminalStatus = (status) => {
    return ["completed", "failed", "cancelled"].includes(
        String(status || "").toLowerCase(),
    );
};

/**
 * Admin export details and live progress monitoring component.
 */
export default function ExportDetails({ exportStatusUrl, exportIndexUrl }) {
    const [exportData, setExportData] = useState(null);
    const [loading, setLoading] = useState(true);
    const [refreshing, setRefreshing] = useState(false);
    const [error, setError] = useState("");
    const [lastChecked, setLastChecked] = useState(null);

    /**
     * Fetch the latest export status from the Laravel API.
     */
    const fetchExportStatus = useCallback(
        async (signal) => {
            if (!exportStatusUrl) {
                setError("Export status URL is missing.");
                setLoading(false);
                return null;
            }

            try {
                setRefreshing(true);

                const response = await fetch(exportStatusUrl, {
                    method: "GET",
                    credentials: "same-origin",
                    headers: {
                        Accept: "application/json",
                        "X-Requested-With": "XMLHttpRequest",
                    },
                    signal,
                });

                if (!response.ok) {
                    if (response.status === 401 || response.status === 403) {
                        throw new Error(
                            "You are not authorized to view this export.",
                        );
                    }

                    if (response.status === 404) {
                        throw new Error("Export record was not found.");
                    }

                    throw new Error(
                        `Unable to fetch export status. HTTP ${response.status}`,
                    );
                }

                const result = await response.json();

                setExportData(result);
                setError("");
                setLastChecked(new Date());

                return result;
            } catch (requestError) {
                if (requestError.name === "AbortError") {
                    return null;
                }

                setError(
                    requestError.message ||
                        "Something went wrong while fetching export status.",
                );

                return null;
            } finally {
                setLoading(false);
                setRefreshing(false);
            }
        },
        [exportStatusUrl],
    );

    /**
     * Load the export initially and refresh it every three seconds.
     */
    useEffect(() => {
        const controller = new AbortController();
        let timer = null;
        let isActive = true;

        const refresh = async () => {
            const result = await fetchExportStatus(controller.signal);

            if (!isActive || controller.signal.aborted) {
                return;
            }

            const currentStatus = result?.status ?? exportData?.status;

            if (!isTerminalStatus(currentStatus)) {
                timer = window.setTimeout(refresh, 3000);
            }
        };

        refresh();

        return () => {
            isActive = false;
            controller.abort();

            if (timer) {
                window.clearTimeout(timer);
            }
        };
    }, [fetchExportStatus]);

    /**
     * Manually refresh the export status.
     */
    const handleManualRefresh = async () => {
        await fetchExportStatus();
    };

    if (loading && !exportData) {
        return (
            <div className="aed-page">
                <div className="aed-loading-card">
                    <div className="aed-spinner"></div>
                    <h3>Loading Export Details</h3>
                    <p>Fetching the latest export information...</p>
                </div>
            </div>
        );
    }

    if (!exportData && error) {
        return (
            <div className="aed-page">
                <div className="aed-error-card">
                    <div className="aed-error-icon">!</div>
                    <h3>Unable to Load Export</h3>
                    <p>{error}</p>

                    <button
                        type="button"
                        className="aed-button aed-button-primary"
                        onClick={handleManualRefresh}
                        disabled={refreshing}
                    >
                        {refreshing ? "Retrying..." : "Try Again"}
                    </button>

                    {exportIndexUrl && (
                        <a href={exportIndexUrl} className="aed-back-button">
                            Back to Downloads
                        </a>
                    )}
                </div>
            </div>
        );
    }

    const status = String(exportData?.status || "").toLowerCase();

    const totalRecords = Number(exportData?.total_records || 0);
    const processedRecords = Number(exportData?.processed_records || 0);
    const remainingRecords = Number(
        exportData?.remaining_records ??
            Math.max(0, totalRecords - processedRecords),
    );

    const percentage = Math.min(
        100,
        Math.max(
            0,
            Number(
                exportData?.percentage ??
                    (totalRecords > 0
                        ? (processedRecords / totalRecords) * 100
                        : 0),
            ),
        ),
    );

    const estimatedSeconds = exportData?.estimated_seconds_remaining;

    const isCompleted = status === "completed";
    const isFailed = status === "failed";
    const isCancelled = status === "cancelled";
    const isProcessing = status === "processing";
    const isQueued = status === "queued";

    return (
        <div className="aed-page">
            {/* Page heading */}
            <div className="aed-topbar">
                <div>
                    <div className="aed-breadcrumb">
                        Admin <span>/</span> Downloads <span>/</span> Export
                        Details
                    </div>

                    <h1>Export Monitoring</h1>

                    <p>
                        Monitor export progress and processing information in
                        real time.
                    </p>
                </div>

                <div className="aed-topbar-actions">
                    {exportIndexUrl && (
                        <a
                            href={exportIndexUrl}
                            className="aed-button aed-button-secondary"
                        >
                            ← Back to Downloads
                        </a>
                    )}

                    <button
                        type="button"
                        className="aed-button aed-button-primary"
                        onClick={handleManualRefresh}
                        disabled={refreshing}
                    >
                        <span className={refreshing ? "aed-refresh-spin" : ""}>
                            ↻
                        </span>
                        {refreshing ? "Refreshing..." : "Refresh"}
                    </button>
                </div>
            </div>

            {/* API error notice */}
            {error && (
                <div className="aed-inline-error">
                    <strong>Update failed:</strong> {error}
                </div>
            )}

            {/* Export title and status */}
            <section className="aed-export-header">
                <div className="aed-export-heading">
                    <div className="aed-export-icon">
                        <span>⇩</span>
                    </div>

                    <div>
                        <div className="aed-export-eyebrow">
                            EXPORT ID #{exportData?.id ?? "—"}
                        </div>

                        <h2>{exportData?.title || "Export Details"}</h2>

                        <p>{exportData?.type || "Data Export"}</p>
                    </div>
                </div>

                <div className="aed-status-area">
                    <span className={`aed-status-badge aed-status-${status}`}>
                        <span className="aed-status-dot"></span>
                        {getStatusLabel(status)}
                    </span>

                    <span className="aed-last-updated">
                        Last checked:{" "}
                        {lastChecked
                            ? lastChecked.toLocaleTimeString("en-IN")
                            : "—"}
                    </span>
                </div>
            </section>

            {/* Main progress section */}
            <section className="aed-card aed-progress-card">
                <div className="aed-section-heading">
                    <div>
                        <h3>Export Progress</h3>
                        <p>Live processing progress from the export record.</p>
                    </div>

                    <div className="aed-percentage">
                        {percentage.toFixed(2)}%
                    </div>
                </div>

                <div className="aed-progress-track">
                    <div
                        className={`aed-progress-fill ${
                            isFailed || isCancelled ? "aed-progress-failed" : ""
                        }`}
                        style={{
                            width: `${percentage}%`,
                        }}
                    ></div>
                </div>

                <div className="aed-progress-labels">
                    <span>
                        {formatNumber(processedRecords)} records processed
                    </span>

                    <span>{formatNumber(totalRecords)} total records</span>
                </div>

                {isProcessing && (
                    <div className="aed-live-indicator">
                        <span className="aed-live-dot"></span>
                        Live monitoring active · Refreshing every 3 seconds
                    </div>
                )}

                {isQueued && (
                    <div className="aed-queued-message">
                        Export is waiting in the queue for a worker to process
                        it.
                    </div>
                )}

                {isCompleted && (
                    <div className="aed-completed-message">
                        <span>✓</span>
                        Export completed successfully.
                    </div>
                )}

                {isFailed && (
                    <div className="aed-failed-message">
                        Export processing failed.
                    </div>
                )}

                {isCancelled && (
                    <div className="aed-failed-message">
                        This export was cancelled.
                    </div>
                )}
            </section>

            {/* Metric cards */}
            <section className="aed-metrics-grid">
                <div className="aed-card aed-metric-card">
                    <div className="aed-metric-top">
                        <span>Total Records</span>
                        <span className="aed-metric-icon">▤</span>
                    </div>

                    <strong>{formatNumber(totalRecords)}</strong>

                    <small>Records requested for export</small>
                </div>

                <div className="aed-card aed-metric-card">
                    <div className="aed-metric-top">
                        <span>Processed Records</span>
                        <span className="aed-metric-icon aed-icon-success">
                            ✓
                        </span>
                    </div>

                    <strong>{formatNumber(processedRecords)}</strong>

                    <small>Records successfully processed</small>
                </div>

                <div className="aed-card aed-metric-card">
                    <div className="aed-metric-top">
                        <span>Remaining Records</span>
                        <span className="aed-metric-icon aed-icon-warning">
                            ◷
                        </span>
                    </div>

                    <strong>{formatNumber(remainingRecords)}</strong>

                    <small>Records remaining to process</small>
                </div>

                <div className="aed-card aed-metric-card">
                    <div className="aed-metric-top">
                        <span>Estimated Time</span>
                        <span className="aed-metric-icon">◴</span>
                    </div>

                    <strong className="aed-time-value">
                        {isCompleted
                            ? "Completed"
                            : isQueued
                              ? "Waiting"
                              : formatDuration(estimatedSeconds)}
                    </strong>

                    <small>Estimated remaining duration</small>
                </div>
            </section>

            {/* Export information */}
            <section className="aed-card aed-information-card">
                <div className="aed-section-heading">
                    <div>
                        <h3>Export Information</h3>
                        <p>Export execution and file information.</p>
                    </div>
                </div>

                <div className="aed-information-grid">
                    <div className="aed-information-item">
                        <span>Export ID</span>
                        <strong>#{exportData?.id ?? "—"}</strong>
                    </div>

                    <div className="aed-information-item">
                        <span>Export Type</span>
                        <strong>{exportData?.type || "—"}</strong>
                    </div>

                    <div className="aed-information-item">
                        <span>Started At</span>
                        <strong>
                            {formatDateTime(exportData?.started_at)}
                        </strong>
                    </div>

                    <div className="aed-information-item">
                        <span>Completed At</span>
                        <strong>
                            {formatDateTime(exportData?.completed_at)}
                        </strong>
                    </div>

                    <div className="aed-information-item">
                        <span>Last Database Update</span>
                        <strong>
                            {formatDateTime(exportData?.updated_at)}
                        </strong>
                    </div>

                    <div className="aed-information-item">
                        <span>Current Status</span>
                        <strong>{getStatusLabel(status)}</strong>
                    </div>

                    <div className="aed-information-item aed-file-information">
                        <span>Export File</span>
                        <strong>
                            {exportData?.file_name || "File not generated yet"}
                        </strong>
                    </div>
                </div>
            </section>

            {/* Error details */}
            {isFailed && exportData?.error_message && (
                <section className="aed-card aed-error-details">
                    <h3>Failure Details</h3>
                    <p>{exportData.error_message}</p>
                </section>
            )}

            {/* Completed download section */}
            {isCompleted && exportData?.download_url && (
                <section className="aed-card aed-download-card">
                    <div>
                        <h3>Your export is ready</h3>
                        <p>
                            The export file has been generated successfully. You
                            can now download it.
                        </p>
                    </div>

                    <a
                        href={exportData.download_url}
                        className="aed-button aed-button-primary"
                    >
                        ↓ Download Export
                    </a>
                </section>
            )}

            {/* Footer */}
            <div className="aed-footer">
                <span>Export ID: #{exportData?.id ?? "—"}</span>

                <span>
                    {isTerminalStatus(status)
                        ? "Automatic monitoring stopped."
                        : "Automatic monitoring is active."}
                </span>
            </div>
        </div>
    );
}
