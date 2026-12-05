import numpy as np
from scipy.io import wavfile
from PIL import Image, ImageDraw, ImageColor
import sys

class Waveform:
    def __init__(self, filename):
        self.filename = filename
        self.sample_rate = None
        self.data = None
        self.channels = None
        self.duration = None
        self.get_info()

    def get_info(self):
        try:
            self.sample_rate, data = wavfile.read(self.filename)
            self.data = data / np.max(np.abs(data))
            self.channels = data.shape[1] if len(data.shape) > 1 else 1
            self.duration = self.data.shape[0] / self.sample_rate
        except Exception as e:
            raise Exception(f"Failed to get audio info: {str(e)}")

    def get_waveform_data(self, width):
        step = len(self.data) // width

        if self.channels == 2:
            self.data = self.data.mean(axis=1)
        
        waveform = np.array([
            [np.min(self.data[i:i + step]), np.max(self.data[i:i + step])]
            for i in range(0, len(self.data), step)
        ])

        return waveform

    def get_waveform_image(self, bg_color='#272b2e', color='#645f7c', width=1920, height=400, stroke_width=2):
        waveform_data = self.get_waveform_data(width)
        
        img = Image.new('RGBA', (width, height), bg_color)
        draw = ImageDraw.Draw(img)
        color_rgb = ImageColor.getrgb(color)

        center = height // 2

        for x in range(len(waveform_data)):
            min_val, max_val = waveform_data[x]
            min_y = int(center * (1 - min_val))
            max_y = int(center * (1 - max_val))
            draw.line([(x, min_y), (x, max_y)], fill=color_rgb, width=stroke_width)

        img.save('waveform.webp', format='WEBP')

if __name__ == "__main__":
    if len(sys.argv) < 2:
        print("Usage: python app.py <audio_file>")
        sys.exit(1)

    filename = sys.argv[1]
    waveform = Waveform(filename)
    waveform.get_waveform_image(
        bg_color='#272b2e',
        color='#645f7c',
        width=1920,
        height=400,
        stroke_width=2
    )
