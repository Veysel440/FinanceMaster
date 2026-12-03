"use client";

import React, { useCallback, useMemo, useState } from "react";
import Cropper from "react-easy-crop";
import { useTranslations } from "next-intl";
import type { Area } from "react-easy-crop";
import { getCroppedBlob } from "../utils/cropImage";

type Props = {
    file: File;
    onCancel: () => void;
    onCropped: (blob: Blob) => void;
};

const AvatarCropper: React.FC<Props> = ({ file, onCancel, onCropped }) => {
    const t = useTranslations("common.avatar");
    const [crop, setCrop] = useState<{ x: number; y: number }>({ x: 0, y: 0 });
    const [zoom, setZoom] = useState<number>(1.2);
    const [croppedPixels, setCroppedPixels] = useState<Area | null>(null);

    const objectUrl = useMemo(() => URL.createObjectURL(file), [file]);

    const onCropComplete = useCallback(
        (_croppedArea: Area, croppedAreaPixels: Area) => {
            setCroppedPixels(croppedAreaPixels);
        },
        []
    );

    const handleDone = useCallback(async () => {
        if (!croppedPixels) return;
        try {
            const blob = await getCroppedBlob(objectUrl, croppedPixels);
            onCropped(blob);
        } finally {
            URL.revokeObjectURL(objectUrl);
        }
    }, [croppedPixels, objectUrl, onCropped]);

    const handleCancel = useCallback(() => {
        URL.revokeObjectURL(objectUrl);
        onCancel();
    }, [objectUrl, onCancel]);

    return (
        <div className="fixed inset-0 bg-ink/50 z-50 flex items-center justify-center">
            <div className="w-[90vw] max-w-md rounded-[4px] border border-rule-strong bg-sheet p-4 text-ink">
                <div className="relative w-full h-64">
                    <Cropper
                        image={objectUrl}
                        crop={crop}
                        zoom={zoom}
                        aspect={1}
                        onCropChange={setCrop}
                        onZoomChange={setZoom}
                        onCropComplete={onCropComplete}
                        cropShape="round"
                        showGrid={false}
                        restrictPosition
                    />
                </div>

                <div className="flex items-center justify-between mt-3">
                    <input
                        type="range"
                        aria-label={t("zoom")}
                        min={1}
                        max={3}
                        step={0.01}
                        value={zoom}
                        onChange={(e) => setZoom(Number(e.target.value))}
                        className="w-2/3 accent-[var(--accent)]"
                    />
                    <div className="flex gap-2">
                        <button onClick={handleCancel} className="rounded-[3px] border border-rule-strong px-3 py-1 text-sm hover:bg-paper-2">
                            {t("cancel")}
                        </button>
                        <button
                            onClick={handleDone}
                            disabled={!croppedPixels}
                            className="rounded-[3px] bg-accent px-3 py-1 text-sm font-semibold text-accent-ink hover:bg-accent-hover disabled:opacity-60"
                        >
                            {t("save")}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
};

export default AvatarCropper;
